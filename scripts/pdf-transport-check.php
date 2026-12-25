<?php

// Synthetic regression with unavailable parent system temp and no database use.
if((!in_array(PHP_SAPI,['cli','cgi-fcgi'],true)||getenv('REQUEST_METHOD')!==false)||getenv('APP_ENV')!=='testing'||getenv('CACHE_STORE')!=='array')exit(2);
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(config('cache.default')!=='array'||is_dir(sys_get_temp_dir()))exit(2);
$private=storage_path('app/private');
$before=glob($private.'/pdf-render-*')?:[];
putenv('APP_KEY=synthetic-parent-marker');
putenv('DB_PASSWORD=synthetic-parent-marker');
putenv('GOOGLE_CLIENT_SECRET=synthetic-parent-marker');
$pdf=app(App\Services\PenjanaPdf::class);
$bytes=$pdf->render('<html><body><h1>Ujian Sintetik</h1><p>RM 123.45</p></body></html>');
if(!str_starts_with($bytes,'%PDF-')||!str_ends_with(rtrim($bytes),'%%EOF'))exit(3);
try {
    $pdf->render('');
    exit(4);
} catch(Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException) {
    // A worker failure must release its lock and remove its workspace.
}
$second=$pdf->render('<html><body><h1>Ujian Semula</h1></body></html>');
if(!str_starts_with($second,'%PDF-'))exit(5);
if((glob($private.'/pdf-render-*')?:[])!==$before)exit(6);
echo "Private PDF process transport: unavailable system temp, env isolation, cleanup and retry passed.\n";
