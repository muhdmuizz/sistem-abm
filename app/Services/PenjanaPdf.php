<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;

/** Explicitly bounded offline renderer, isolated from the web application's PHP memory pool. */
final class PenjanaPdf
{
    public function render(string $html): string
    {
        abort_if(strlen($html)>1500000,422,'Skop laporan terlalu besar. Kecilkan pilihan dan cuba semula.');
        // Serialize expensive PDF rendering on this instance. A failed render is
        // recoverable, and the lease also expires if the web worker crashes.
        $lock=Cache::lock('abm-pdf-render',40);
        if(!$lock->get())throw new ServiceUnavailableHttpException(2,'PDF sedang dijana. Cuba lagi sebentar.');
        try {
            $file=PHP_OS_FAMILY==='Windows'?'php.exe':'php';
            $binary=dirname(PHP_BINARY).DIRECTORY_SEPARATOR.$file;
            if(!is_file($binary))$binary=PHP_BINDIR.DIRECTORY_SEPARATOR.$file;
            if(!is_file($binary))throw new \RuntimeException('PHP CLI unavailable');
            $command=[$binary];
            if($ini=php_ini_loaded_file())array_push($command,'-c',$ini);
            array_push($command,'-d','memory_limit=192M','-d','display_errors=stderr','-d','log_errors=0',base_path('scripts/render-report.php'));
            // Child needs only its executable, ordinary OS paths, local fonts and
            // a trusted HTML stream. Never pass DB passwords, app keys or tokens.
            $environment=[];
            foreach(array_unique(array_merge(array_keys(getenv()),array_keys($_ENV),array_keys($_SERVER))) as $key)$environment[$key]=false;
            foreach(['PATH','Path','SystemRoot','SYSTEMROOT','WINDIR','TEMP','TMP','TMPDIR'] as $key) {
                $value=getenv($key);if($value!==false)$environment[$key]=$value;
            }
            $process=new Process($command,base_path(),$environment,$html,25);
            $process->run();
            $bytes=$process->getOutput();
            if(!$process->isSuccessful()||!str_starts_with($bytes,'%PDF-')||strlen($bytes)>20000000)throw new \RuntimeException('PDF rendering failed');
            return $bytes;
        } catch(Throwable $exception) {
            // Child errors may contain input/render paths; log only the type.
            Log::warning('abm.pdf.render_failed',['exception_type'=>get_class($exception)]);
            throw new ServiceUnavailableHttpException(null,'PDF tidak dapat dijana. Kecilkan skop atau cuba lagi.');
        } finally { $lock->release(); }
    }
}
