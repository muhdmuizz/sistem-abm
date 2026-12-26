#!/usr/bin/env python3
"""Bounded ABM database backup job. Explicit configuration, no live activation."""
import argparse
import configparser
import datetime as dt
import fcntl
import hashlib
import json
import os
import re
import stat
import subprocess
import sys
import tempfile
import time
import uuid
from pathlib import Path

UTC = dt.timezone.utc
NAME = re.compile(r"abm-\d{8}T\d{6}Z-[0-9a-f]{32}\.dump\.age\Z")
COMMIT = re.compile(r"[0-9a-f]{40}\Z")
RECIPIENT = re.compile(r"age1[0-9a-z]{58}\Z")
PROD_DATABASES = {"sistem_abm", "sistem_abm_production"}
PROD_USERS = {"sistem_abm_backup", "abm_backup"}
MAX_SECONDS = 1200


class BackupError(Exception):
    """Only safe, bounded error codes are displayed."""


def require(condition, code):
    if not condition:
        raise BackupError(code)


def now():
    return dt.datetime.now(UTC)


def iso(value):
    return value.isoformat(timespec="seconds").replace("+00:00", "Z")


def timestamp(value):
    require(isinstance(value, str), "invalid_timestamp")
    try:
        parsed = dt.datetime.fromisoformat(value.replace("Z", "+00:00"))
    except ValueError as exc:
        raise BackupError("invalid_timestamp") from exc
    require(parsed.tzinfo is not None, "invalid_timestamp")
    return parsed.astimezone(UTC)


def private_path(value, directory=False):
    path = Path(value)
    require(path.is_absolute() and not path.is_symlink(), "unsafe_private_path")
    info = path.stat()
    require(info.st_uid == os.getuid() and not info.st_mode & 0o077, "unsafe_private_permissions")
    require(stat.S_ISDIR(info.st_mode) if directory else stat.S_ISREG(info.st_mode), "unsafe_private_type")
    return path.resolve(strict=True)


def read_json(path):
    with private_path(path).open(encoding="utf-8") as stream:
        value = json.load(stream)
    require(isinstance(value, dict), "invalid_json")
    return value


def fsync_dir(path):
    fd = os.open(path, os.O_RDONLY | os.O_DIRECTORY)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


def atomic_json(path, data):
    with tempfile.NamedTemporaryFile(mode="w", encoding="utf-8", dir=path.parent, delete=False) as stream:
        temp = Path(stream.name)
        try:
            json.dump(data, stream, sort_keys=True, separators=(",", ":"))
            stream.write("\n")
            stream.flush()
            os.fsync(stream.fileno())
        except BaseException:
            temp.unlink(missing_ok=True)
            raise
    try:
        os.replace(temp, path)
        fsync_dir(path.parent)
    finally:
        temp.unlink(missing_ok=True)


def digest(path):
    result = hashlib.sha256()
    with path.open("rb") as stream:
        for data in iter(lambda: stream.read(1024 * 1024), b""):
            result.update(data)
    return result.hexdigest()


def load_config(path):
    c = read_json(path)
    required = {"enabled", "mode", "database", "db_user", "db_port", "pgpass_file",
                "spool_dir", "recipient", "rclone_config", "destination", "app_commit"}
    require(required <= c.keys() and c.keys() <= required | {"drive_folder_id"}, "invalid_config_keys")
    require(c["enabled"] is True and c["mode"] in {"synthetic", "production"}, "backup_disabled")
    require(type(c["db_port"]) is int and 1 <= c["db_port"] <= 65535, "invalid_db_port")
    require(isinstance(c["app_commit"], str) and COMMIT.fullmatch(c["app_commit"]), "invalid_app_commit")
    require(isinstance(c["recipient"], str) and RECIPIENT.fullmatch(c["recipient"]), "invalid_age_recipient")
    c["spool_dir"] = private_path(c["spool_dir"], directory=True)
    c["pgpass_file"] = private_path(c["pgpass_file"])
    c["rclone_config"] = private_path(c["rclone_config"])
    if c["mode"] == "synthetic":
        require(re.fullmatch(r"sistem_abm_d08_[a-z0-9_]{1,40}|sistem_abm_testing", c["database"]),
                "unsafe_synthetic_database")
        require(re.fullmatch(r"[a-z_][a-z0-9_]{0,62}", c["db_user"]), "invalid_synthetic_user")
        require("drive_folder_id" not in c, "synthetic_destination_must_be_local")
        dest = private_path(c["destination"], directory=True)
        require(dest != c["spool_dir"] and not dest.is_relative_to(c["spool_dir"])
                and not c["spool_dir"].is_relative_to(dest), "overlapping_destination")
        c["destination"] = str(dest)
    else:
        require(c["database"] in PROD_DATABASES and c["db_user"] in PROD_USERS, "unsafe_production_database")
        require(c["destination"] == "abm-backup:", "unsafe_production_destination")
        folder_id = c.get("drive_folder_id", "")
        require(isinstance(folder_id, str) and re.fullmatch(r"[A-Za-z0-9_-]{10,100}", folder_id),
                "unverified_drive_folder")
        config = configparser.ConfigParser(interpolation=None, strict=True)
        with c["rclone_config"].open(encoding="utf-8") as stream:
            config.read_file(stream)
        require(config.sections() == ["abm-backup"], "non_dedicated_rclone_config")
        remote = config["abm-backup"]
        allowed = {"type", "scope", "root_folder_id", "client_id", "client_secret", "token"}
        require(set(remote) <= allowed and remote.get("type") == "drive"
                and remote.get("scope") == "drive.file" and remote.get("root_folder_id") == folder_id
                and bool(remote.get("client_id")) and bool(remote.get("token")),
                "unsafe_drive_scope_or_root")
    return c


class Job:
    def __init__(self, config):
        self.c = config
        self.spool = config["spool_dir"]
        self.deadline = time.monotonic() + MAX_SECONDS
        self.pending = self.spool / "pending"
        self.state = self.spool / "last-success.json"
        # Bind unfinished jobs and success receipts to the approved destination,
        # source, recipient and version without storing any token or plaintext key.
        bound = {k: str(config[k]) for k in ("mode", "database", "db_user", "db_port",
                                             "destination", "recipient", "app_commit")}
        bound["drive_folder_id"] = config.get("drive_folder_id", "")
        self.binding = hashlib.sha256(json.dumps(bound, sort_keys=True).encode()).hexdigest()
        # No ambient PG*, RCLONE*, proxy or application credential environment.
        self.env = {"PATH": "/usr/bin:/bin", "LANG": "C.UTF-8", "TZ": "UTC",
                    "PGPASSFILE": str(config["pgpass_file"]), "PGCONNECT_TIMEOUT": "5",
                    "PGAPPNAME": "abm_backup", "PGOPTIONS": "-c default_transaction_read_only=on",
                    "HOME": str(self.spool)}
        if config["mode"] == "synthetic":
            for k in ("PATH", "LD_LIBRARY_PATH"):
                if k in os.environ:
                    self.env[k] = os.environ[k]

    def remaining(self):
        budget = self.deadline - time.monotonic()
        require(budget > 0, "job_timeout")
        return budget

    def run_command(self, args, code, stdout=subprocess.PIPE, timeout=300):
        try:
            result = subprocess.run(args, env=self.env, stdin=subprocess.DEVNULL,
                                    stdout=stdout, stderr=subprocess.DEVNULL,
                                    timeout=min(timeout, self.remaining()), check=False)
        except (OSError, subprocess.TimeoutExpired) as exc:
            raise BackupError(code) from exc
        require(result.returncode == 0, code)
        return result.stdout

    def args_db(self):
        return ["--host=127.0.0.1", "--port=" + str(self.c["db_port"]),
                "--username=" + self.c["db_user"], "--dbname=" + self.c["database"], "--no-password"]

    def verify_source(self):
        query = ("SELECT current_database(), current_user, host(inet_server_addr()), "
                 "current_setting('server_version_num'), rolsuper, rolcreatedb, rolcreaterole, rolbypassrls, "
                 "has_database_privilege(current_user,current_database(),'CREATE'), "
                 "has_schema_privilege(current_user,'public','CREATE'), "
                 "(SELECT count(*) FROM public.migrations) FROM pg_roles WHERE rolname=current_user")
        output = self.run_command(["psql", "--no-psqlrc", "--set=ON_ERROR_STOP=1", "-At", *self.args_db(),
                                   "--command", query], "database_preflight_failed", timeout=20)
        parts = output.decode().strip().split("|")
        require(len(parts) == 11 and parts[:3] == [self.c["database"], self.c["db_user"], "127.0.0.1"]
                and parts[4:8] == ["f"] * 4, "unsafe_database_identity")
        if self.c["mode"] == "production":
            require(parts[8:10] == ["f", "f"], "unsafe_backup_role")
        version = int(parts[3])
        require(version // 10000 in {16, 18} and int(parts[10]) > 0, "unsupported_database_baseline")
        tool = self.run_command(["pg_dump", "--version"], "pg_dump_version_failed", timeout=10)
        match = re.search(r"PostgreSQL\) (\d+)\.", tool.decode())
        require(match and int(match[1]) == version // 10000, "pg_dump_major_mismatch")
        return {"postgres_version_num": version, "migrations_preflight": int(parts[10])}

    def build_pending(self):
        source = self.verify_source()
        started = now()
        name = "abm-" + started.strftime("%Y%m%dT%H%M%SZ") + "-" + uuid.uuid4().hex + ".dump.age"
        # No plaintext dump on disk; both pipe participants must succeed independently.
        with tempfile.TemporaryDirectory(dir=self.spool, prefix="staging-") as staging:
            stage = Path(staging)
            output = stage / name
            dump = encrypt = None
            try:
                with output.open("xb") as stream:
                    dump = subprocess.Popen(["pg_dump", *self.args_db(), "--format=custom", "--no-owner",
                                             "--no-privileges"], env=self.env, stdin=subprocess.DEVNULL,
                                            stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)
                    try:
                        encrypt = subprocess.Popen(["age", "--encrypt", "--recipient", self.c["recipient"]],
                                                   env=self.env, stdin=dump.stdout, stdout=stream,
                                                   stderr=subprocess.DEVNULL)
                    finally:
                        dump.stdout.close()
                    require(encrypt.wait(timeout=self.remaining()) == 0, "encryption_failed")
                    require(dump.wait(timeout=self.remaining()) == 0, "pg_dump_failed")
                    stream.flush()
                    os.fsync(stream.fileno())
            except (OSError, subprocess.TimeoutExpired) as exc:
                raise BackupError("archive_generation_failed") from exc
            finally:
                for process in (encrypt, dump):
                    if process is not None and process.poll() is None:
                        process.kill()
                        process.wait()
            require(output.stat().st_size > 0, "empty_archive")
            manifest = {"version": 1, "mode": self.c["mode"], "archive": name,
                        "snapshot_started_at": iso(started),
                        "app_commit": self.c["app_commit"], "configuration_binding": self.binding, **source,
                        "bytes": output.stat().st_size, "sha256": digest(output),
                        "encryption": "age-native-X25519"}
            atomic_json(stage / "manifest.json", manifest)
            require(not self.pending.exists() and not self.pending.is_symlink(), "pending_exists")
            stage.rename(self.pending)
            fsync_dir(self.spool)
        return manifest

    def validate_pending(self):
        directory = private_path(self.pending, directory=True)
        manifest = read_json(directory / "manifest.json")
        name = manifest.get("archive", "")
        require(isinstance(name, str) and NAME.fullmatch(name), "invalid_pending_name")
        require(set(p.name for p in directory.iterdir()) == {name, "manifest.json"}, "unexpected_pending_files")
        archive = private_path(directory / name)
        require(manifest.get("version") == 1 and manifest.get("mode") == self.c["mode"]
                and manifest.get("app_commit") == self.c["app_commit"]
                and manifest.get("configuration_binding") == self.binding
                and manifest.get("bytes") == archive.stat().st_size
                and manifest.get("sha256") == digest(archive)
                and timestamp(manifest["snapshot_started_at"]) <= now(),
                "invalid_pending_manifest")
        return manifest

    def remote_args(self):
        return ["rclone", "--config", str(self.c["rclone_config"]), "--retries", "1",
                "--low-level-retries", "1", "--contimeout", "15s", "--timeout", "60s",
                "--log-level", "ERROR"]

    def remote_path(self, name):
        require(isinstance(name, str) and (NAME.fullmatch(name)
                or name.endswith(".json") and NAME.fullmatch(name[:-5])), "invalid_remote_name")
        root = self.c["destination"]
        return root + name if root.endswith(":") else str(Path(root) / name)

    def remote_count(self, name):
        output = self.run_command([*self.remote_args(), "lsjson", self.c["destination"],
                                   "--files-only", "--max-depth", "1", "--include", name], "remote_listing_failed")
        entries = json.loads(output)
        require(isinstance(entries, list), "invalid_remote_listing")
        return sum(1 for item in entries if item.get("Name") == name and not item.get("IsDir"))

    def transfer_and_verify(self, source, name):
        count = self.remote_count(name)
        require(count <= 1, "duplicate_remote_name")
        target = self.remote_path(name)
        if count == 0:
            # On ambiguous failure, do not blind-retry a write in this invocation.
            self.run_command([*self.remote_args(), "copyto", str(source), target,
                              "--immutable", "--checksum"], "upload_failed", timeout=600)
        require(self.remote_count(name) == 1, "remote_not_unique")
        # Verify actual downloaded bytes rather than merely trusting an upload response.
        with tempfile.TemporaryFile(dir=self.spool) as downloaded:
            self.run_command([*self.remote_args(), "cat", target, "--count", str(source.stat().st_size + 1)], "download_failed",
                             stdout=downloaded, timeout=600)
            downloaded.seek(0)
            sha = hashlib.sha256()
            size = 0
            for chunk in iter(lambda: downloaded.read(1024 * 1024), b""):
                sha.update(chunk)
                size += len(chunk)
            require(size == source.stat().st_size and sha.hexdigest() == digest(source),
                    "remote_integrity_failure")

    def run(self):
        lock_path = self.spool / "backup.lock"
        with os.fdopen(os.open(lock_path, os.O_CREAT | os.O_RDWR | os.O_NOFOLLOW, 0o600), "rb") as lock:
            info = os.fstat(lock.fileno())
            require(stat.S_ISREG(info.st_mode) and info.st_uid == os.getuid() and not info.st_mode & 0o077,
                    "unsafe_lock_file")
            try:
                fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            except BlockingIOError as exc:
                raise BackupError("backup_already_running") from exc
            if not self.pending.exists():
                require(not self.pending.is_symlink(), "unsafe_pending")
                self.build_pending()
            manifest = self.validate_pending()
            name = manifest["archive"]
            self.transfer_and_verify(self.pending / name, name)
            self.transfer_and_verify(self.pending / "manifest.json", name + ".json")
            receipt = {**manifest, "verified_at": iso(now())}
            if self.state.exists():
                previous = read_json(self.state)
                require(timestamp(previous["snapshot_started_at"]) <= timestamp(receipt["snapshot_started_at"]),
                        "recovery_point_would_regress")
            atomic_json(self.state, receipt)
            # Delete only this known temporary ciphertext after both remote objects verify.
            finished = self.spool / ("completed-" + uuid.uuid4().hex)
            self.pending.rename(finished)
            fsync_dir(self.spool)
            (finished / name).unlink()
            (finished / "manifest.json").unlink()
            finished.rmdir()
            fsync_dir(self.spool)
            current_age = max(0, int((now() - timestamp(receipt["snapshot_started_at"])).total_seconds()))
            print(json.dumps({"status": "verified", "archive": name, "age_seconds": current_age}))
            return 0

    def status(self, maximum):
        require(maximum in {3600, 86400}, "invalid_recovery_objective")
        if not self.state.exists():
            print(json.dumps({"status": "missing", "max_age_seconds": maximum}))
            return 2
        receipt = read_json(self.state)
        require(receipt.get("mode") == self.c["mode"] and NAME.fullmatch(receipt.get("archive", ""))
                and receipt.get("configuration_binding") == self.binding, "invalid_receipt")
        snapshot = timestamp(receipt["snapshot_started_at"])
        verified = timestamp(receipt["verified_at"])
        current = now()
        require(snapshot <= verified <= current, "invalid_receipt_time")
        age = int((current - snapshot).total_seconds())
        level = "breached" if age >= maximum else "warning" if age >= maximum * 3 // 4 else "verified"
        print(json.dumps({"status": level, "age_seconds": age, "max_age_seconds": maximum,
                          "pending": self.pending.exists(), "archive": receipt["archive"]}))
        return 2 if level == "breached" else 1 if level == "warning" else 0


def main():
    os.umask(0o077)
    parser = argparse.ArgumentParser()
    parser.add_argument("--config", required=True)
    parser.add_argument("action", choices=("run", "status"))
    parser.add_argument("--max-age", type=int, choices=(3600, 86400), default=3600)
    args = parser.parse_args()
    try:
        job = Job(load_config(args.config))
        return job.run() if args.action == "run" else job.status(args.max_age)
    except BackupError as exc:
        print(json.dumps({"status": "failed", "reason": str(exc)}), file=sys.stderr)
    except (OSError, ValueError, TypeError, KeyError, AttributeError, configparser.Error):
        print(json.dumps({"status": "failed", "reason": "invalid_configuration_or_io"}), file=sys.stderr)
    return 2


if __name__ == "__main__":
    sys.exit(main())
