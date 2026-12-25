<?php

require __DIR__ . '/../vendor/autoload.php';

// Consumers of the package are expected to define PATH_TMP
define('PATH_TMP', sys_get_temp_dir() . '/g4-image-tests-' . getmypid() . '/');

register_shutdown_function(function () {
    if (is_dir(PATH_TMP)) {
        array_map('unlink', glob(PATH_TMP . '*'));
        rmdir(PATH_TMP);
    }
});
