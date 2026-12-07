<?php
declare(strict_types=1);

// Disposable PHP development server router. Serve only existing public static assets.
$public=realpath(dirname(__DIR__,2).'/public');
$path=rawurldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH) ?: '/');
$file=realpath($public.$path);
if ($file!==false && str_starts_with($file,$public.DIRECTORY_SEPARATOR)
    && is_file($file) && in_array(strtolower(pathinfo($file,PATHINFO_EXTENSION)),
        ['js','css','png','jpg','jpeg','webp','svg','ico','woff','woff2'],true)) {
    return false;
}
require $public.'/index.php';
