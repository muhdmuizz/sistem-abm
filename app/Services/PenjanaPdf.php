<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;

/** Bounded offline renderer, independent of the web worker's system temp directory. */
final class PenjanaPdf
{
    private const MAX_OUTPUT = 20000000;

    public function render(string $html): string
    {
        abort_if(strlen($html)>1500000,422,'Skop laporan terlalu besar. Kecilkan pilihan dan cuba semula.');
        $lock=Cache::lock('abm-pdf-render',40);
        if(!$lock->get())throw new ServiceUnavailableHttpException(2,'PDF sedang dijana. Cuba lagi sebentar.');
        $dir=null;
        $process=null;
        $stage='private_workspace';
        try {
            // Symfony's Windows pipes depend on the web worker's system temp directory.
            // Use one unique private workspace and explicit native file descriptors.
            $private=realpath(storage_path('app/private'));
            if($private===false||!is_dir($private)||!is_writable($private))throw new \RuntimeException('Private render directory unavailable');
            $candidate=$private.DIRECTORY_SEPARATOR.'pdf-render-'.bin2hex(random_bytes(16));
            if(!mkdir($candidate,0700))throw new \RuntimeException('Private render workspace unavailable');
            $dir=$candidate;
            $input=$dir.DIRECTORY_SEPARATOR.'input.html';
            $output=$dir.DIRECTORY_SEPARATOR.'output.pdf';
            if(file_put_contents($input,$html,LOCK_EX)!==strlen($html))throw new \RuntimeException('Render input write failed');
            unset($html);

            $stage='process_start';
            $file=PHP_OS_FAMILY==='Windows'?'php.exe':'php';
            $binary=dirname(PHP_BINARY).DIRECTORY_SEPARATOR.$file;
            if(!is_file($binary))$binary=PHP_BINDIR.DIRECTORY_SEPARATOR.$file;
            if(!is_file($binary))throw new \RuntimeException('PHP CLI unavailable');
            $command=[$binary];
            if($ini=php_ini_loaded_file())array_push($command,'-c',$ini);
            array_push($command,'-d','memory_limit=192M','-d','display_errors=stderr','-d','log_errors=0',
                '-d','sys_temp_dir='.$dir,base_path('scripts/render-report.php'));

            // A non-null env completely replaces the parent environment.
            $environment=['TEMP'=>$dir,'TMP'=>$dir,'TMPDIR'=>$dir];
            foreach(['PATH','SystemRoot','WINDIR'] as $key) {
                $value=getenv($key);if($value!==false)$environment[$key]=$value;
            }
            $discard=PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';
            $process=proc_open($command,[
                0=>['file',$input,'rb'],
                1=>['file',$output,'wb'],
                2=>['file',$discard,'wb'],
            ],$pipes,base_path(),$environment,['bypass_shell'=>true]);
            if(!is_resource($process))throw new \RuntimeException('PDF renderer could not start');

            $stage='process_run';
            $deadline=hrtime(true)+25000000000;
            do {
                $status=proc_get_status($process);
                clearstatcache(true,$output);
                $size=is_file($output)?filesize($output):false;
                if($size!==false&&$size>self::MAX_OUTPUT)throw new \RuntimeException('PDF output limit exceeded');
                if(!$status['running'])break;
                if(hrtime(true)>=$deadline)throw new \RuntimeException('PDF render deadline exceeded');
                usleep(25000);
            } while(true);
            $exit=$status['exitcode'];
            $closed=proc_close($process);
            $process=null;
            if(($exit>=0?$exit:$closed)!==0||$size===false||$size<5)throw new \RuntimeException('PDF render failed');

            $stage='output_validation';
            $bytes=file_get_contents($output,false,null,0,self::MAX_OUTPUT+1);
            if($bytes===false||!str_starts_with($bytes,'%PDF-')||strlen($bytes)>self::MAX_OUTPUT
                ||!str_ends_with(rtrim($bytes),"%%EOF"))throw new \RuntimeException('PDF output invalid');
            return $bytes;
        } catch(Throwable $exception) {
            Log::warning('abm.pdf.render_failed',['stage'=>$stage,'exception_type'=>get_class($exception)]);
            throw new ServiceUnavailableHttpException(null,'PDF tidak dapat dijana. Kecilkan skop atau cuba lagi.');
        } finally {
            try {
                if(is_resource($process)) {
                    if(proc_get_status($process)['running'])proc_terminate($process,9);
                    proc_close($process);
                }
                if($dir!==null&&is_dir($dir)&&!is_link($dir)) {
                    foreach(new \FilesystemIterator($dir,\FilesystemIterator::SKIP_DOTS) as $entry) {
                        if($entry->isFile()||$entry->isLink())@unlink($entry->getPathname());
                    }
                    if(!@rmdir($dir))Log::warning('abm.pdf.workspace_cleanup_failed');
                }
            } catch(Throwable) {
                Log::warning('abm.pdf.workspace_cleanup_failed');
            } finally { $lock->release(); }
        }
    }
}
