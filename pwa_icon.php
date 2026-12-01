<?php
header("Content-Type: image/png");
$im = @imagecreate(512, 512) or die("Cannot Initialize new GD image stream");
$background_color = imagecolorallocate($im, 37, 99, 235); // Blue
$text_color = imagecolorallocate($im, 255, 255, 255); // White
imagestring($im, 5, 200, 250, "ERP", $text_color);
imagepng($im);
imagedestroy($im);
?>