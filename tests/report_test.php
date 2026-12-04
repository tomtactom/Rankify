<?php
require_once __DIR__.'/../inc/report.php';
$cards=['a'=>['title'=>'Neugier','subtitle'=>'Beschreibung'],'b'=>['title'=>'Ruhe','subtitle'=>'Beschreibung']];
$scores=['a'=>75.0,'b'=>25.0];
$text=rankifyReportText('Beispiel',$cards,$scores,'binary-v1','full',1,null,null,'de','bradleyterry');
if(strpos($text,'Bradley')===false||strpos($text,'Thurstone')!==false)throw new RuntimeException('Falsche Methodenreferenz');
$pdf=rankifyReport('Beispiel',$cards,$scores,'binary-v1','full',1,null,null,null,'bradleyterry','S');
if(substr($pdf,0,4)!=='%PDF'||strlen($pdf)<1000)throw new RuntimeException('PDF-Export fehlgeschlagen');
echo "Report test passed\n";
