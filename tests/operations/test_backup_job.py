import contextlib
import importlib.util
import io
import json
import os
import tempfile
import unittest
from datetime import timedelta
from pathlib import Path
from unittest.mock import patch

MODULE = Path(__file__).resolve().parents[2] / "scripts/operations/backup_job.py"
SPEC = importlib.util.spec_from_file_location("backup_job", MODULE)
backup = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(backup)


class BackupJobTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.spool = self.root / "spool"
        self.dest = self.root / "dest"
        self.spool.mkdir(mode=0o700)
        self.dest.mkdir(mode=0o700)
        self.pgpass = self.root / "pgpass"
        self.remote = self.root / "rclone.conf"
        for file in (self.pgpass, self.remote):
            file.write_text("")
            file.chmod(0o600)
        self.cfg_path = self.root / "backup.json"
        self.config = dict(enabled=True, mode="synthetic", database="sistem_abm_d08_test",
                           db_user="d08_app", db_port=55478, pgpass_file=str(self.pgpass),
                           spool_dir=str(self.spool), recipient="age1" + "a" * 58,
                           rclone_config=str(self.remote), destination=str(self.dest),
                           app_commit="a" * 40)
        self.write_config()
        self.job = backup.Job(backup.load_config(self.cfg_path))

    def write_config(self):
        self.cfg_path.write_text(json.dumps(self.config))
        self.cfg_path.chmod(0o600)

    def pending(self, age=0):
        self.job.pending.mkdir(mode=0o700)
        name = "abm-20261226T000000Z-" + "a" * 32 + ".dump.age"
        archive = self.job.pending / name
        archive.write_bytes(b"encrypted-test")
        archive.chmod(0o600)
        manifest = dict(version=1, mode="synthetic", archive=name,
                        snapshot_started_at=backup.iso(backup.now()-timedelta(seconds=age)),
                        app_commit="a"*40, configuration_binding=self.job.binding, bytes=archive.stat().st_size, sha256=backup.digest(archive))
        old_mask = os.umask(0o077)
        try:
            backup.atomic_json(self.job.pending / "manifest.json", manifest)
        finally:
            os.umask(old_mask)
        return name

    def status(self, age=None):
        if age is not None:
            name = "abm-20261226T000000Z-"+"a"*32+".dump.age"
            backup.atomic_json(self.job.state, {
                "mode":"synthetic", "archive":name, "configuration_binding":self.job.binding,
                "snapshot_started_at":backup.iso(backup.now()-timedelta(seconds=age)),
                "verified_at":backup.iso(backup.now())})
        with contextlib.redirect_stdout(io.StringIO()):
            return self.job.status(3600)

    def test_disabled_and_incorrect_database_rejected(self):
        self.config["enabled"] = False
        self.write_config()
        with self.assertRaisesRegex(backup.BackupError, "backup_disabled"):
            backup.load_config(self.cfg_path)
        self.config.update(enabled=True, database="e_nota_minta")
        self.write_config()
        with self.assertRaisesRegex(backup.BackupError, "unsafe_synthetic_database"):
            backup.load_config(self.cfg_path)

    def test_private_config_and_destination(self):
        self.cfg_path.chmod(0o644)
        with self.assertRaisesRegex(backup.BackupError, "unsafe_private_permissions"):
            backup.load_config(self.cfg_path)
        self.config["destination"] = str(self.spool)
        self.write_config()
        with self.assertRaisesRegex(backup.BackupError, "overlapping_destination"):
            backup.load_config(self.cfg_path)

    def test_production_requires_exact_restricted_drive_scope(self):
        self.config.update(mode="production", database="sistem_abm_production", db_user="sistem_abm_backup",
                           destination="abm-backup:", drive_folder_id="syntheticFolderId123")
        self.write_config()
        self.remote.write_text("[abm-backup]\ntype=drive\nscope=drive\nroot_folder_id=syntheticFolderId123\nclient_id=fake\ntoken=fake\n")
        with self.assertRaisesRegex(backup.BackupError, "unsafe_drive_scope_or_root"):
            backup.load_config(self.cfg_path)
        self.remote.write_text("[abm-backup]\ntype=drive\nscope=drive.file\nroot_folder_id=syntheticFolderId123\nclient_id=fake\ntoken=fake\n")
        self.assertEqual(backup.load_config(self.cfg_path)["destination"], "abm-backup:")
        self.remote.write_text(self.remote.read_text()+"impersonate=person@example.invalid\n")
        with self.assertRaisesRegex(backup.BackupError, "unsafe_drive_scope_or_root"):
            backup.load_config(self.cfg_path)

    def test_source_database_wrong_identity_or_privilege(self):
        for answer in (b"e_nota_minta|d08_app|127.0.0.1|160016|f|f|f|f|t|t|59",
                       b"sistem_abm_d08_test|d08_app|127.0.0.1|160016|t|f|f|f|t|t|59"):
            with self.subTest(answer=answer), patch.object(self.job, "run_command", return_value=answer):
                with self.assertRaisesRegex(backup.BackupError, "unsafe_database_identity"):
                    self.job.verify_source()

    def test_dump_version_mismatch(self):
        correct = b"sistem_abm_d08_test|d08_app|127.0.0.1|160016|f|f|f|f|t|t|59"
        with patch.object(self.job, "run_command", side_effect=[correct,b"pg_dump (PostgreSQL) 18.1"]):
            with self.assertRaisesRegex(backup.BackupError, "pg_dump_major_mismatch"):
                self.job.verify_source()

    def test_invalid_pending_digest_does_not_upload(self):
        name = self.pending()
        (self.job.pending / name).write_bytes(b"tampered")
        with patch.object(self.job, "transfer_and_verify") as transfer:
            with self.assertRaisesRegex(backup.BackupError, "invalid_pending_manifest"):
                self.job.run()
        transfer.assert_not_called()
        self.assertFalse(self.job.state.exists())

    def test_failed_manifest_leaves_pending_and_retry_reuses_ciphertext(self):
        name = self.pending()
        original = (self.job.pending / name).read_bytes()
        with patch.object(self.job, "transfer_and_verify", side_effect=[None,backup.BackupError("upload_failed")]):
            with self.assertRaisesRegex(backup.BackupError, "upload_failed"):
                self.job.run()
        self.assertEqual((self.job.pending / name).read_bytes(), original)
        self.assertFalse(self.job.state.exists())
        with patch.object(self.job, "transfer_and_verify") as transfer, patch.object(self.job, "build_pending") as build:
            with contextlib.redirect_stdout(io.StringIO()):
                self.assertEqual(self.job.run(),0)
        self.assertEqual([call.args[1] for call in transfer.call_args_list], [name,name+".json"])
        build.assert_not_called()
        self.assertFalse(self.job.pending.exists())
        self.assertEqual(backup.read_json(self.job.state)["archive"],name)

    def test_duplicate_remote_names_refuse_write(self):
        name = self.pending()
        with patch.object(self.job, "remote_count", return_value=2), patch.object(self.job,"run_command") as command:
            with self.assertRaisesRegex(backup.BackupError,"duplicate_remote_name"):
                self.job.transfer_and_verify(self.job.pending/name,name)
        command.assert_not_called()

    def test_existing_ciphertext_verified_not_reuploaded(self):
        name = self.pending()
        source = self.job.pending / name
        def readback(args, code, stdout, timeout):
            self.assertIn("cat", args)
            stdout.write(source.read_bytes())
        with patch.object(self.job, "remote_count", return_value=1), patch.object(self.job,"run_command",side_effect=readback) as command:
            self.job.transfer_and_verify(source,name)
        self.assertEqual(command.call_count,1)

    def test_corrupt_remote_not_accepted(self):
        name = self.pending()
        source = self.job.pending / name
        def readback(args, code, stdout, timeout):
            stdout.write(b"wrong")
        with patch.object(self.job, "remote_count", return_value=1), patch.object(self.job,"run_command",side_effect=readback):
            with self.assertRaisesRegex(backup.BackupError,"remote_integrity_failure"):
                self.job.transfer_and_verify(source,name)

    def test_status_age_missing_warning_breached(self):
        self.assertEqual(self.status(),2)
        self.assertEqual(self.status(1),0)
        self.assertEqual(self.status(2800),1)
        self.assertEqual(self.status(3601),2)

    def test_status_cli_read_only_monitor_signals_and_safe_failure(self):
        # Execute the actual CLI entry point against the temporary synthetic config.
        # A status probe must not invoke a backup, database or transfer command.
        import sys

        def read_status():
            before = self.job.state.read_bytes() if self.job.state.exists() else None
            out, err = io.StringIO(), io.StringIO()
            previous_mask = os.umask(0o077)
            try:
                with patch.object(sys, "argv", ["backup_job.py", "--config", str(self.cfg_path),
                                                "status", "--max-age", "3600"]), \
                     patch.object(backup.Job, "run_command") as command, \
                     patch.object(backup.Job, "run") as run, \
                     contextlib.redirect_stdout(out), contextlib.redirect_stderr(err):
                    code = backup.main()
                command.assert_not_called()
                run.assert_not_called()
            finally:
                os.umask(previous_mask)
            after = self.job.state.read_bytes() if self.job.state.exists() else None
            self.assertEqual(before, after)
            raw = out.getvalue() or err.getvalue()
            for private in (str(self.pgpass), str(self.remote), str(self.root),
                            self.config["recipient"], self.config["db_user"]):
                self.assertNotIn(private, raw)
            return code, json.loads(raw)

        self.assertEqual(read_status(), (2, {"status": "missing", "max_age_seconds": 3600}))
        for age, expected_code, expected_status in ((10, 0, "verified"), (2800, 1, "warning"),
                                                    (3601, 2, "breached")):
            with self.subTest(age=age):
                self.status(age)  # Write only a synthetic local receipt; no actual backup.
                code, payload = read_status()
                self.assertEqual(code, expected_code)
                self.assertEqual(payload["status"], expected_status)
                self.assertEqual(payload["max_age_seconds"], 3600)
                self.assertGreaterEqual(payload["age_seconds"], age)
                self.assertEqual(set(payload), {"status", "age_seconds", "max_age_seconds", "pending", "archive"})

        self.job.state.write_text("malformed synthetic receipt")
        code, payload = read_status()
        self.assertEqual(code, 2)
        self.assertEqual(payload, {"status": "failed", "reason": "invalid_configuration_or_io"})

    def test_changed_destination_or_key_invalidates_pending_and_receipt(self):
        self.pending()
        changed = dict(self.job.c, recipient="age1" + "b" * 58)
        altered = backup.Job(changed)
        with self.assertRaisesRegex(backup.BackupError, "invalid_pending_manifest"):
            altered.validate_pending()
        self.assertEqual(self.status(1), 0)
        with self.assertRaisesRegex(backup.BackupError, "invalid_receipt"):
            altered.status(3600)

    def test_lock_rejects_overlapping_job(self):
        import fcntl
        with (self.spool/"backup.lock").open("wb") as lock:
            (self.spool/"backup.lock").chmod(0o600)
            fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
            with self.assertRaisesRegex(backup.BackupError,"backup_already_running"):
                self.job.run()


if __name__ == "__main__":
    unittest.main()
