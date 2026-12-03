<?php
/*
 * tema_hook.php — memasang tema gelap (assets/tema.css + assets/tema.js) ke SEMUA halaman
 * HTML (termasuk admin) secara otomatis, tanpa mengubah satu per satu file halaman.
 * Dipanggil dari akhir includes/functions.php. Halaman non-HTML (ekspor, JSON) tidak disentuh.
 * Untuk mematikan: hapus baris "tema_hook" di includes/functions.php.
 */
if (PHP_SAPI !== 'cli' && !defined('TEMA_HOOK')) {
    define('TEMA_HOOK', 1);
    ob_start(function ($buf) {
        if (!is_string($buf) || stripos($buf, '</head>') === false || stripos($buf, '<body') === false) {
            return false;
        }
        foreach (headers_list() as $h) {
            if (stripos($h, 'content-type:') === 0 && stripos($h, 'html') === false) {
                return false;
            }
        }
        $root   = str_replace('\\', '/', (string)realpath(dirname(__DIR__)));
        $script = str_replace('\\', '/', (string)realpath($_SERVER['SCRIPT_FILENAME'] ?? ''));
        $sn     = $_SERVER['SCRIPT_NAME'] ?? '';
        if ($root === '' || $script === '' || strncasecmp($script, $root . '/', strlen($root) + 1) !== 0) {
            return false;
        }
        $rel = substr($script, strlen($root) + 1);
        if (strlen($sn) < strlen($rel) || strcasecmp(substr($sn, -strlen($rel)), $rel) !== 0) {
            return false;
        }
        $base = substr($sn, 0, strlen($sn) - strlen($rel));
        $v = '7';

        if (stripos($buf, 'assets/tema.css') === false) {
            $buf = preg_replace('~</head>~i', '<link rel="stylesheet" href="' . $base . 'assets/tema.css?v=' . $v . "\">\n</head>", $buf, 1);
        }
        if (!preg_match('~<body[^>]*class="[^"]*\btema\b~i', $buf)) {
            $buf = preg_replace_callback('~<body(\s[^>]*)?>~i', function ($m) {
                $a = $m[1] ?? '';
                if (preg_match('~class="~i', $a)) {
                    $a = preg_replace('~class="~i', 'class="tema ', $a, 1);
                } else {
                    $a .= ' class="tema"';
                }
                return '<body' . $a . '>';
            }, $buf, 1);
        }
        if (stripos($buf, 'assets/tema.js') === false) {
            $pos = strripos($buf, '</body>');
            $tag = '<script src="' . $base . 'assets/tema.js?v=' . $v . "\" defer></script>\n";
            $buf = $pos === false ? $buf . $tag : substr($buf, 0, $pos) . $tag . substr($buf, $pos);
        }
        return $buf;
    });
}
