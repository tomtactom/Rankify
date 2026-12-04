<?php
$dir=__DIR__.'/../data/contact';
if(is_dir($dir))foreach(glob($dir.'/*.json')?:[] as $file){
 $data=json_decode(@file_get_contents($file),true);
 $created=$data['time']??@filemtime($file);
 if($created && time()-$created>86400)@unlink($file);
}
