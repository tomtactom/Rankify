<?php
require_once __DIR__.'/ranking.php';
require_once __DIR__.'/sources.php';
function rankifyReportSources($name,$method) {
    $sources=[];
    foreach(rankifySources() as [$label,$author,$publication,$tail,$url]) {
        $matches=stripos($name,$label)!==false || ($label==='Schwartz'&&stripos($name,'Schwartz')!==false) || ($label==='Sachse'&&stripos($name,'Sachse')!==false) || ($label==='Denkstile'&&stripos($name,'Thinking Styles')!==false);
        if($label==='Bradley–Terry')$matches=$method==='bradleyterry';
        if($label==='Thurstone')$matches=$method==='thurstone';
        if($matches)$sources[]=$author.' '.$publication.$tail.' '.$url;
    }
    return $sources;
}
function rankifyReportText($name,$cards,$scores,$version,$mode,$n,$adaptive=null,$reference=null,$lang='de',$method=null) {
    $de=$lang==='de'; $prob=rankifyIsProbability($version);
    $lines=[$de?'Rankify – individuelles Präferenzprofil':'Rankify – individual preference profile',
        ($de?'Kartenset: ':'Card set: ').$name,($de?'Modus / Scoreversion: ':'Mode / score version: ').$mode.' / '.$version.($method?' / '.$method:''),
        ($de?'Paarvergleiche: ':'Paired comparisons: ').($n??($de?'nicht dokumentiert':'not recorded')),
        ($de?'Skala: ':'Scale: ').($prob?($de?'mittlere modellbasierte Gewinnwahrscheinlichkeit (0–100 %), kein Prozentrang':'mean model-predicted win probability (0–100%), not a percentile'):($de?'Punkte':'points')), '',
        $de?'Rang | Karte | Wert':'Rank | Card | Score'];
    $rank=0;$prev=null;$pos=0;
    foreach($scores as $id=>$score) {
        if(!isset($cards[$id]))continue;
        $pos++;if($prev===null||$prev!=$score)$rank=$pos;$prev=$score;
        $line=$rank.' | '.$cards[$id]['title'].' | '.number_format((float)$score,2,$de?',':'.','').($prob?' %':'');
        if(isset($adaptive['rank_intervals'][$id])) { $r=$adaptive['rank_intervals'][$id];$line.=' | '.($de?'Rangintervall ':'Rank interval ').$r['low'].'–'.$r['high']; }
        if(!empty($reference['items'][$id]))$line.=' | PR '.round($reference['items'][$id]['percentile']);
        $lines[]=$line;
    }
    if(!empty($reference['items']))$lines[]=($de?'Vergleichsstichprobe (selbstselektiv, nicht repräsentativ): n = ':'Self-selected, nonrepresentative reference sample: n = ').$reference['n'];
    $lines[]='';$lines[]=$de?'Interpretation: relative Präferenzen innerhalb dieses Sets. Kein diagnostischer Test, keine absolute Merkmalsausprägung. Gerundete Gleichstände teilen sich den Rang.':'Interpretation: relative preferences within this set; not a diagnostic test or absolute trait measure. Rounded ties share rank.';
    if($adaptive)$lines[]=$de?'Rangintervalle sind modellbasierte Unsicherheitsschätzungen, keine validierten Messfehlerintervalle.':'Rank intervals reflect model-based uncertainty, not validated measurement-error intervals.';
    $lines[]=$de?'Literatur':'References';
    foreach(rankifyReportSources($name,$method) as $source)$lines[]=$source;
    $lines[]='https://rankify.tomaschmann.de/license.php';
    return implode("\n",$lines);
}
function rankifyReport($name,$cards,$scores,$version,$mode,$n,$adaptive=null,$reference=null,$date=null,$method=null,$destination='D') {
    require_once __DIR__.'/../lib/fpdf.php';
    $pdf=new FPDF();$pdf->SetTitle('Rankify - Ergebnisbericht');$pdf->SetAuthor('Rankify');$pdf->SetMargins(18,18,18);$pdf->SetAutoPageBreak(true,18);
    $enc=static function($s){return iconv('UTF-8','Windows-1252//TRANSLIT',(string)$s)?:'';};
    $heading=static function()use($pdf){$pdf->SetTextColor(255,255,255);$pdf->SetFillColor(25,49,71);$pdf->SetFont('Helvetica','B',14);$pdf->Cell(0,12,'  RANKIFY  /  PRAEFERENZPROFIL',0,1,'L',true);$pdf->Ln(5);$pdf->SetTextColor(25,49,71);};
    $pdf->AddPage();$heading();$pdf->SetFont('Helvetica','B',20);$pdf->MultiCell(0,9,$enc($name));$pdf->SetFont('Helvetica','',10);
    $pdf->MultiCell(0,5,$enc('Ergebnisbericht | '.date('d.m.Y', $date?:time()).' | '.$mode.' | '.$version.($method?' | '.$method:'').' | Vergleiche: '.($n??'nicht dokumentiert')));
    $pdf->Ln(3);$pdf->SetFont('Helvetica','',11);$pdf->MultiCell(0,6,$enc('Dein Profil zeigt relative Präferenzen innerhalb dieses Kartensets. Es liefert keine Diagnose und keine absoluten Merkmalswerte. '.(rankifyIsProbability($version)?'Die Prozentwerte sind mittlere modellbasierte Gewinnwahrscheinlichkeiten, keine Prozentränge.':'Die Werte sind Punkte.')));
    $pdf->Ln(5);$rank=0;$pos=0;$prev=null;$max=rankifyIsProbability($version)?100:max(1,max($scores));
    foreach($scores as $id=>$score) {
        if(!isset($cards[$id]))continue;
        if($pdf->GetY()>225){$pdf->AddPage();$heading();}
        $pos++;if($prev===null||$prev!=$score)$rank=$pos;$prev=$score;
        $pdf->SetFont('Helvetica','B',12);$pdf->MultiCell(0,6,$enc($rank.'. '.$cards[$id]['title'].'  |  '.number_format((float)$score,2,',','').(rankifyIsProbability($version)?' %':'')));
        $x=$pdf->GetX();$y=$pdf->GetY()+1;$pdf->SetFillColor(225,234,236);$pdf->Rect($x,$y,174,3,'F');$pdf->SetFillColor(32,124,111);$pdf->Rect($x,$y,174*max(0,min(1,$score/$max)),3,'F');$pdf->Ln(6);
        $pdf->SetFont('Helvetica','',10);$pdf->MultiCell(0,5,$enc($cards[$id]['subtitle']??''));
        if(isset($adaptive['rank_intervals'][$id])){$r=$adaptive['rank_intervals'][$id];$pdf->MultiCell(0,5,$enc('Modellbasiertes Rangintervall: '.$r['low'].'–'.$r['high']));}
        if(isset($reference['items'][$id])){$r=$reference['items'][$id];$pdf->MultiCell(0,5,$enc('PR '.round($r['percentile']).' | M '.round($r['mean'],2).' | SD '.round($r['sd'],2).' | n '.$reference['n']));}
        $pdf->Ln(3);
    }
    $pdf->SetFont('Helvetica','B',12);$pdf->MultiCell(0,7,'Methodik und Grenzen');$pdf->SetFont('Helvetica','',10);
    $pdf->MultiCell(0,5,$enc('Paarvergleichsbasierte Schätzung. Gleichstände auf Basis gerundeter Werte erhalten denselben Rang. Referenzwerte stammen gegebenenfalls aus einer freiwilligen, nicht repräsentativen Stichprobe. Kein validierter psychologischer Test. Quellen: https://rankify.tomaschmann.de/license.php'));
    $sources=rankifyReportSources($name,$method);
    if($sources){$pdf->Ln(4);$pdf->SetFont('Helvetica','B',12);$pdf->MultiCell(0,7,'Literatur');$pdf->SetFont('Helvetica','',9);foreach($sources as $source){$pdf->MultiCell(0,4.5,$enc($source));$pdf->Ln(2);}}
    if($destination!=='S')header('Cache-Control: no-store, private');
    return $pdf->Output($destination,'Rankify-Ergebnisbericht.pdf');
}
