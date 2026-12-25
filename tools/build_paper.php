<?php
if(PHP_SAPI!=='cli'){http_response_code(404); exit;}
require_once dirname(__DIR__).'/paper.php';
$directory=dirname(__DIR__).'/演示素材';
if(!is_dir($directory))mkdir($directory,0755,true);
if (!file_put_contents($directory.'/纸卡听谱.html',km_reader_file())) {
    throw new RuntimeException('Cannot write offline reader.');
}
echo 'OK  Offline sheet reader'.PHP_EOL;
