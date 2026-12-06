<?php
namespace App\Portal;

final class CaptchaImage
{
    public function png(string $code): string
    {
        $image=imagecreatetruecolor(300,88);
        $background=imagecolorallocate($image,237,240,244);
        $ink=imagecolorallocate($image,30,48,66);
        $noise=imagecolorallocate($image,151,165,182);
        imagefill($image,0,0,$background);
        for($i=0;$i<50;$i++){
            imagefilledellipse($image,random_int(2,297),random_int(2,85),random_int(2,4),random_int(2,4),$noise);
        }
        imagesetthickness($image,2);
        for($line=0;$line<2;$line++){
            $phase=random_int(0,628)/100;
            for($x=0;$x<299;$x++){
                $a=(int)(44+20*sin($x/55+$phase));
                $b=(int)(44+20*sin(($x+1)/55+$phase));
                imageline($image,$x,$a,$x+1,$b,$noise);
            }
        }
        for($i=0;$i<strlen($code);$i++){
            $glyph=imagecreatetruecolor(14,20);
            $bg=imagecolorallocate($glyph,237,240,244);
            $fg=imagecolorallocate($glyph,30,48,66);
            imagefill($glyph,0,0,$bg);
            imagestring($glyph,5,2,2,$code[$i],$fg);
            imagecolortransparent($glyph,$bg);
            $scaled=imagescale($glyph,35,50,IMG_NEAREST_NEIGHBOUR);
            imagecolortransparent($scaled,$bg);
            $rotated=imagerotate($scaled,random_int(-16,16),$bg);
            imagecolortransparent($rotated,$bg);
            imagecopy($image,$rotated,5+$i*49,random_int(12,20),0,0,imagesx($rotated),imagesy($rotated));
            imagedestroy($glyph);imagedestroy($scaled);imagedestroy($rotated);
        }
        ob_start();
        imagepng($image);
        $png=ob_get_clean();
        imagedestroy($image);
        return $png;
    }
}
