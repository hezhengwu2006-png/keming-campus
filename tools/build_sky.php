<?php
/** 银河底片。多层不同尺度亮度场、弯曲尘埃带、恒星及远山。只供手动重新绘制。 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/scenery.php';
$rand = scenery_random(20260419);
$w=1200;
$h=760;
$base=imagecreatetruecolor($w,$h);
$fields=array();
foreach (array(7,12,21,38,78,153,293,547,1053) as $j=>$size) {
    $height=(int)ceil($size*$h/$w);
    $noise=imagecreatetruecolor($size,$height);
    for($y=0;$y<$height;$y++) {
        for($x=0;$x<$size;$x++){
            $v=($rand(0,255)<<16) | ($rand(0,255)<<8) | $rand(0,255);
            imagesetpixel($noise,$x,$y,$v);
        }
    }
    $layer=imagescale($noise,$w,$h,IMG_BILINEAR_FIXED);
    $fields[]=$layer;
    imagedestroy($noise);
}
function sky_c($v) {return min(255,max(0,(int)round($v)));}
function stellar_axis($u){return .94-$u*.97+sin(5.4*$u)*.061;}
for ($x=0;$x<$w;$x++) {
    $u=$x/$w;
    $axis=stellar_axis($u);
    for ($y=0;$y<$h;$y++) {
        $v=$y/$h;
        $f=0; $q=0; $z=0; $amp=.54;
        foreach ($fields as $i=>$layer) {
            $rgb=imagecolorat($layer,$x,$y);
            $f+=(($rgb&255)/255-.5)*$amp;
            $q+=((($rgb>>8)&255)/255-.5)*$amp;
            $z+=(($rgb>>16)/255-.5)*($i<3?.17:.28);
            $amp*=.79;
        }
        $shift=$v-$axis + $q*.125;
        $k=abs($shift+.035*$z);
        $spiral=exp(-$k*$k*12);
        $gas=exp(-$k*$k*48);
        $core=exp(-pow(($u-.62),2)*11);
        $fuzzy=max(0, .48+$f*1.15+$z*.68);
        $dust=exp(-pow($shift-.036-$f*.096,2)*698);
        $g=$spiral*(.5+$q*.3) + $gas*$fuzzy*(.85+.6*$core);
        $g=$g*(1-$dust*.78);
        $gold=$core*$gas*max(0, $g-.31);
        $violet=exp(-pow(($u-.86),2)*8)*max(0,$g+$f*.5+.09);
        $blue=exp(-pow(($u-.19),2)*6)*max(0,.38+$q*1.3+$f*.5);
        $sky=exp(-pow($v-.98,2)*19);
        $moon=exp(-pow($u-.32,2)*10-$k*$k*4);
        $bias=$rand(-8,8)*.15;
        $r=4+$g*26+$gold*93+$violet*40+$sky*30+$bias;
        $b=26+$g*77+$violet*43+$blue*28+$sky*50+$moon*5+$bias;
        $green=12+$g*45+$gold*30+$blue*26+$moon*9+$sky*30+$bias;
        imagesetpixel($base,$x,$y,(sky_c($r)<<16)|(sky_c($green)<<8)|sky_c($b));
    }
}
unset($fields);
$w*=2; $h*=2;
$sky=imagescale($base,$w,$h,IMG_BILINEAR_FIXED);
imagedestroy($base);
imageantialias($sky,true);
for($n=0;$n<28400;$n++) {
    $x=$rand(0,$w-1);
    $y=$n<12800 ? $rand(0,$h-1) : (int)($h*stellar_axis($x/$w)+($rand(-180,180)+$rand(-180,180)+$rand(-180,180))*.8);
    if($y<0||$y>=$h)continue;
    $lum=$rand(1,110);
    $rgb=($n%3) ? array(190,216,255) : array(255,229,186);
    if($lum<107){
        imagesetpixel($sky,$x,$y,card_color($sky,$rgb,127-(int)(pow($lum/110,2)*68+8)));
    }else{
        imagefilledellipse($sky,$x,$y,2,2,card_color($sky,$rgb,$rand(22,104)));
    }
    if($n<96) {
        $sz=$rand(3,7);
        glow($sky,$x,$y,$sz*3,$rgb,122,9);
        imagefilledellipse($sky,$x,$y,(int)ceil($sz*.68),(int)ceil($sz*.68),card_color($sky,$rgb,15));
        if($sz>=6) {
            imageline($sky,$x-$sz,$y,$x+$sz,$y,card_color($sky,$rgb,71));
            imageline($sky,$x,$y-$sz,$x,$y+$sz,card_color($sky,$rgb,68));
        }
    }
}
foreach (array(
    array(1318,1360,1334,1409,1366,1382,1411,1375,1340,1344,1290,1345,1314),
    array(1284,1311,1380,1420,1410,1445,1460,1428,1380,1411,1385,1302,1316),
    array(1296,1370,1413,1446,1480,1520,1544,1490,1500,1465,1440,1412,1350)
) as $j=>$points) {
    $rgb=array(0x1d2c4c,0x101c35,0x070f21)[$j];
    $rough=0;
    for($x=0;$x<$w;$x++){
        $seg=intdiv($x,200); $a=($x%200)/200;
        $rough=$rough*.98+$rand(-18,18)*.16;
        $y=$points[$seg]*(1-$a)+$points[$seg+1]*$a+$rough+sin($x*.036+$j)*7+cos($x*.019+$j*3)*9;
        imageline($sky,$x,(int)$y,$x,$h,$rgb);
        if($j===2&&$rand(0,2)===1) {
            $len=$rand(5,28);
            for($k=0;$k<7;$k++) {
                $sy=(int)($y-$len+$k*$len/7);
                $width=(int)($k*$len*.034);
                imagefilledpolygon($sky,array($x,$sy,$x-$width,$sy+10,$x+$width,$sy+10),$rgb);
            }
        }
    }
}
imagejpeg($sky,dirname(__DIR__).'/assets/sky.jpg',95);
echo "OK  $w x $h".PHP_EOL;
