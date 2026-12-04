<?php
require_once __DIR__.'/ranking.php';
require_once __DIR__.'/duration.php';

/** Adaptive Bradley–Terry, Gaussian prior precision .5, Laplace posterior.
 *  Dense linear algebra is deliberately bounded to 150 items. */
function rankifyAdaptiveMode($value) {
    return in_array($value, ['quick','balanced','precise','top10'], true) ? $value : 'full';
}
function rankifyAdaptiveBudget($n, $mode) {
    $factor = ['quick'=>2,'balanced'=>5,'precise'=>10,'top10'=>4][$mode] ?? 0;
    $unique = intdiv($n*max(0,$n-1),2);
    return $factor ? min($unique,$factor*$n) : rankifyPairCount($n);
}
function rankifyAdaptiveSupported($n) { return $n>=2 && $n<=150; }
function rankifyModeSuffix($mode) { return $mode==='full' ? '' : '&mode='.rawurlencode($mode); }
function rankifySessionKey($set,$mode) { return $mode==='full' ? $set : $set.'#adaptive-'.$mode; }
function rankifyAdaptiveVersion($mode) { return 'adaptive-bt-v1-'.$mode; }
function rankifyAdaptiveInitial($ids, $budget, $random=true) {
    $ids=array_values($ids); $n=count($ids);
    if ($random) for($i=$n-1;$i>0;$i--) {
        $j=random_int(0,$i); [$ids[$i],$ids[$j]]=[$ids[$j],$ids[$i]];
    }
    // A shuffled Hamiltonian cycle: connected and equal degree (except n=2).
    $pairs=[];
    if ($n===2) return [[$ids[0],$ids[1]]];
    for($i=0;$i<$n;$i++) $pairs[]=[$ids[$i],$ids[($i+1)%$n]];
    return array_slice($pairs,0,$budget);
}
function rankifyAdaptiveObservations($ids,$answers) {
    $lookup=array_flip(array_map('strval',$ids)); $out=[];
    foreach($answers as $a) {
        $i=$a['id1']??null; $j=$a['id2']??null; $v=$a['bewertung']??null;
        if(!is_scalar($i)||!is_scalar($j)||!isset($lookup[(string)$i],$lookup[(string)$j])||
           (string)$i===(string)$j||!in_array($v,[1,2,3,4,'1','2','3','4'],true)) continue;
        $x=$lookup[(string)$i]; $y=$lookup[(string)$j];
        $out[]=(int)$v<=2?[$x,$y]:[$y,$x];
    }
    return $out;
}
function rankifyAdaptiveCholesky($a) {
    $n=count($a); $l=array_fill(0,$n,array_fill(0,$n,0.0));
    for($i=0;$i<$n;$i++) for($j=0;$j<=$i;$j++) {
        $s=$a[$i][$j];
        for($k=0;$k<$j;$k++) $s-=$l[$i][$k]*$l[$j][$k];
        if($i===$j) {
            if($s<=0||!is_finite($s)) throw new RuntimeException('Invalid posterior precision');
            $l[$i][$j]=sqrt($s);
        } else $l[$i][$j]=$s/$l[$j][$j];
    }
    return $l;
}
function rankifyAdaptiveSolve($l,$b) {
    $n=count($b); $x=$b;
    for($i=0;$i<$n;$i++){
        for($j=0;$j<$i;$j++) $x[$i]-=$l[$i][$j]*$x[$j];
        $x[$i]/=$l[$i][$i];
    }
    return rankifyAdaptiveUpperSolve($l,$x);
}
function rankifyAdaptiveUpperSolve($l,$x) {
    for($i=count($x)-1;$i>=0;$i--){
        for($j=$i+1;$j<count($x);$j++) $x[$i]-=$l[$j][$i]*$x[$j];
        $x[$i]/=$l[$i][$i];
    }
    return $x;
}
function rankifyAdaptiveObjective($theta,$obs,$derivatives=true) {
    $n=count($theta); $loss=0.0; $g=[]; $h=[];
    if($derivatives) $h=array_fill(0,$n,array_fill(0,$n,0.0));
    foreach($theta as $i=>$t){
        $loss+=0.25*$t*$t;
        if($derivatives){$g[$i]=0.5*$t;$h[$i][$i]=0.5;}
    }
    foreach($obs as [$w,$l]){
        $d=$theta[$w]-$theta[$l];
        $loss+=max(0,-$d)+log1p(exp(-abs($d)));
        if($derivatives){
            $p=rankifyCdf($d,'bradleyterry');$q=1-$p;$v=$p*$q;
            $g[$w]-=$q;$g[$l]+=$q;
            $h[$w][$w]+=$v;$h[$l][$l]+=$v;$h[$w][$l]-=$v;$h[$l][$w]-=$v;
        }
    }
    return [$loss,$g,$h];
}
function rankifyAdaptiveFit($ids,$answers,$warm=null) {
    $n=count($ids);
    if(!rankifyAdaptiveSupported($n)) throw new InvalidArgumentException('Unsupported adaptive set size');
    $obs=rankifyAdaptiveObservations($ids,$answers);
    $theta=is_array($warm)&&count($warm)===$n ? array_values($warm) : array_fill(0,$n,0.0);
    for($iter=0;$iter<40;$iter++){
        [$loss,$g,$h]=rankifyAdaptiveObjective($theta,$obs);
        if(max(array_map('abs',$g))<1e-7) break;
        $step=rankifyAdaptiveSolve(rankifyAdaptiveCholesky($h),$g);
        $slope=0.0;foreach($g as $i=>$v)$slope+=$v*$step[$i];
        $scale=1.0;$accepted=false;
        for($attempt=0;$attempt<24;$attempt++,$scale*=0.5){
            $trial=[];foreach($theta as $i=>$v)$trial[]=$v-$scale*$step[$i];
            if(rankifyAdaptiveObjective($trial,$obs,false)[0]<=$loss-1e-4*$scale*$slope){
                $theta=$trial;$accepted=true;break;
            }
        }
        if(!$accepted)break;
    }
    [,,$h]=rankifyAdaptiveObjective($theta,$obs);
    $l=rankifyAdaptiveCholesky($h);
    $cov=array_fill(0,$n,array_fill(0,$n,0.0));
    for($j=0;$j<$n;$j++){
        $e=array_fill(0,$n,0.0);$e[$j]=1.0;
        $col=rankifyAdaptiveSolve($l,$e);
        foreach($col as $i=>$v)$cov[$i][$j]=$v;
    }
    return ['theta'=>$theta,'cov'=>$cov,'chol'=>$l,'obs'=>$obs];
}
function rankifyAdaptiveNext($ids,$fit,$mode='balanced') {
    $n=count($ids);$theta=$fit['theta'];$cov=$fit['cov'];$used=[];
    foreach($fit['obs'] as [$i,$j])$used[min($i,$j).':'.max($i,$j)]=true;
    $sorted=$theta;arsort($sorted,SORT_NUMERIC);$order=array_keys($sorted);
    $k=min(10,$n-1);
    $boundary=($theta[$order[$k-1]]+$theta[$order[$k]])/2;
    $best=null;$bestScore=-INF;
    for($i=0;$i<$n-1;$i++)for($j=$i+1;$j<$n;$j++){
        if(isset($used[$i.':'.$j]))continue;
        $d=$theta[$i]-$theta[$j];$p=rankifyCdf($d,'bradleyterry');
        $v=max(0,$cov[$i][$i]+$cov[$j][$j]-2*$cov[$i][$j]);
        $ig=0.5*log1p($p*(1-$p)*$v);
        // Approximate marginal rank-order entropy (not exact joint rank entropy).
        $q=rankifyCdf($d/sqrt(max($v,1e-12)),'thurstone');
        $q=max(1e-12,min(1-1e-12,$q));
        $entropy=-($q*log($q)+(1-$q)*log1p(-$q))/log(2);
        $score=$ig*(0.5+0.5*$entropy);
        if($mode==='top10'){
            $nearI=exp(-0.5*($theta[$i]-$boundary)**2/max($cov[$i][$i],1e-9));
            $nearJ=exp(-0.5*($theta[$j]-$boundary)**2/max($cov[$j][$j],1e-9));
            $score*=0.25+0.75*max($nearI,$nearJ);
        }
        if($score>$bestScore){$bestScore=$score;$best=[$ids[$i],$ids[$j]];}
    }
    return $best;
}
function rankifyAdaptiveUniform(&$counter) {
    // Deterministic posterior simulation, independent of global PHP RNG state.
    $v=unpack('N',substr(hash('sha256','rankify-posterior-v1:'.($counter++),true),0,4))[1];
    return ($v+0.5)/4294967296.0;
}
function rankifyAdaptiveSummary($ids,$answers,$draws=400) {
    $fit=rankifyAdaptiveFit($ids,$answers);$n=count($ids);$theta=$fit['theta'];
    $ranks=array_fill(0,$n,[]);$top=array_fill(0,$n,0);$counter=0;
    $k=min(10,$n);$scores=[];
    for($i=0;$i<$n;$i++){
        $sum=0;for($j=0;$j<$n;$j++)if($i!==$j)$sum+=rankifyCdf($theta[$i]-$theta[$j],'bradleyterry');
        $scores[$ids[$i]]=round(100*$sum/($n-1),2);
    }
    for($s=0;$s<$draws;$s++){
        $z=[];
        while(count($z)<$n){
            $r=sqrt(-2*log(rankifyAdaptiveUniform($counter)));$a=2*M_PI*rankifyAdaptiveUniform($counter);
            $z[]=$r*cos($a);if(count($z)<$n)$z[]=$r*sin($a);
        }
        $noise=rankifyAdaptiveUpperSolve($fit['chol'],$z);$sample=[];
        foreach($theta as $i=>$t)$sample[$i]=$t+$noise[$i];
        arsort($sample,SORT_NUMERIC);$rank=1;
        foreach($sample as $i=>$unused){$ranks[$i][]=$rank;if($rank<=$k)$top[$i]++;$rank++;}
    }
    $intervals=[];
    foreach($ids as $i=>$id){
        sort($ranks[$i],SORT_NUMERIC);
        $intervals[$id]=['low'=>$ranks[$i][(int)floor(0.025*($draws-1))],
            'high'=>$ranks[$i][(int)ceil(0.975*($draws-1))],
            'top_k_probability'=>round($top[$i]/$draws,3)];
    }
    arsort($scores,SORT_NUMERIC);
    return ['scores'=>$scores,'rank_intervals'=>$intervals,'top_k'=>$k,'posterior_draws'=>$draws];
}
