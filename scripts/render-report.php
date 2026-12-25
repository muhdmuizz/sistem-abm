<?php

// Offline CLI renderer; no app bootstrap, network, credentials or shell.
if(PHP_SAPI!=='cli')exit(1);
foreach(['APP_KEY','DB_PASSWORD','GOOGLE_CLIENT_SECRET'] as $secret)if(getenv($secret)!==false)exit(1);
require dirname(__DIR__).'/vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

try {
    $html=stream_get_contents(STDIN,1500001);
    if($html===false||$html===''||strlen($html)>1500000)exit(2);
    $private=realpath(dirname(__DIR__).'/storage/app/private');
    $temp=realpath(sys_get_temp_dir());
    if($private===false||$temp===false||dirname($temp)!==$private
        ||!preg_match('/^pdf-render-[0-9a-f]{32}$/D',basename($temp)))exit(2);
    $options=new Options;
    $options->setIsRemoteEnabled(false);
    $options->setIsPhpEnabled(false);
    $options->setIsJavascriptEnabled(false);
    $options->setAllowedProtocols(['data://']);
    $options->setDefaultFont('DejaVu Sans');
    $options->setIsFontSubsettingEnabled(true);
    $options->setChroot($private);
    $options->setTempDir($temp);
    $pdf=new Dompdf($options);
    $pdf->setPaper('A4','landscape');
    $pdf->loadHtml($html,'UTF-8');
    $pdf->render();
    $canvas=$pdf->getCanvas();
    $font=$pdf->getFontMetrics()->getFont('DejaVu Sans','normal');
    $canvas->page_text($canvas->get_width()-80,$canvas->get_height()-26,'{PAGE_NUM} / {PAGE_COUNT}',$font,8,[0.38,0.44,0.51]);
    $bytes=$pdf->output();
    if(strlen($bytes)>20000000||fwrite(STDOUT,$bytes)!==strlen($bytes))exit(3);
} catch(Throwable) { fwrite(STDERR,'PDF rendering failed');exit(3); }
