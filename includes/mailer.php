<?php
/*
 * Pengirim email sederhana (tanpa library tambahan).
 *
 * Pengaturan dibaca dari halaman admin "Pengaturan Email" (tersimpan di database).
 * Bila belum pernah disimpan di sana, dipakai nilai dari includes/config_fitur.php.
 *
 * kirim_email($to, $subject, $body) -> [bool berhasil, string keterangan]
 */

// Kunci di tabel pengaturan untuk konfigurasi email
function mail_kunci() {
    return ['mail_mode', 'mail_from', 'mail_from_name', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'smtp_pass', 'smtp_verify'];
}

/**
 * Konfigurasi email yang berlaku sekarang.
 * @return array mode, from, from_name, host, port, secure, user, pass, verify, sumber ('admin' | 'file')
 */
function mail_cfg() {
    $c = [
        'mode'      => MAIL_MODE,
        'from'      => MAIL_FROM,
        'from_name' => MAIL_FROM_NAME,
        'host'      => SMTP_HOST,
        'port'      => (int)SMTP_PORT,
        'secure'    => SMTP_SECURE,
        'user'      => SMTP_USER,
        'pass'      => SMTP_PASS,
        'verify'    => (bool)SMTP_VERIFY_TLS,
        'sumber'    => 'file',
    ];

    if (function_exists('db')) {
        try {
            $k  = mail_kunci();
            $st = db()->prepare('SELECT k, v FROM pengaturan WHERE k IN (' . implode(',', array_fill(0, count($k), '?')) . ')');
            $st->execute($k);
            $d = [];
            foreach ($st->fetchAll() as $r) {
                $d[$r['k']] = $r['v'];
            }
            if (isset($d['mail_mode']) && $d['mail_mode'] !== '') {
                $c['sumber'] = 'admin';
                $c['mode']   = $d['mail_mode'];
                if (isset($d['mail_from']))      { $c['from']      = $d['mail_from']; }
                if (isset($d['mail_from_name'])) { $c['from_name'] = $d['mail_from_name']; }
                if (isset($d['smtp_host']))      { $c['host']      = $d['smtp_host']; }
                if (isset($d['smtp_port']))      { $c['port']      = (int)$d['smtp_port']; }
                if (isset($d['smtp_secure']))    { $c['secure']    = $d['smtp_secure']; }
                if (isset($d['smtp_user']))      { $c['user']      = $d['smtp_user']; }
                if (isset($d['smtp_pass']))      { $c['pass']      = $d['smtp_pass']; }
                if (isset($d['smtp_verify']))    { $c['verify']    = $d['smtp_verify'] === '1'; }
            }
        } catch (Throwable $t) {
            error_log('mail_cfg: ' . $t->getMessage()); // jatuh ke config_fitur.php
        }
    }
    return $c;
}

function mail_bersih_header($s) {
    return trim(str_replace(["\r", "\n", "\0"], ' ', (string)$s));
}

function mail_mime($s) {
    return '=?UTF-8?B?' . base64_encode(mail_bersih_header($s)) . '?=';
}

function kirim_email($to, $subject, $body) {
    $to = mail_bersih_header($to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return [false, 'alamat email tujuan tidak valid'];
    }
    $subject = mail_bersih_header($subject);
    $c = mail_cfg();

    if ($c['mode'] === 'log') {
        $f = __DIR__ . '/mail.log';
        $isi = '[' . date('Y-m-d H:i:s') . "] KE: $to | SUBJEK: $subject\n$body\n" . str_repeat('-', 60) . "\n";
        if (@file_put_contents($f, $isi, FILE_APPEND | LOCK_EX) === false) {
            return [false, 'tidak bisa menulis includes/mail.log'];
        }
        return [true, 'dicatat di log (mode uji, belum benar-benar terkirim)'];
    }

    if ($c['mode'] === 'mail') {
        $h = 'From: ' . mail_mime($c['from_name']) . ' <' . mail_bersih_header($c['from']) . ">\r\n"
           . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
        $ok = @mail($to, mail_mime($subject), $body, $h);
        return $ok ? [true, 'terkirim'] : [false, 'fungsi mail() PHP gagal (sendmail belum dikonfigurasi?)'];
    }

    if ($c['mode'] === 'smtp') {
        return smtp_kirim($to, $subject, $body, $c);
    }

    return [false, 'mode email tidak dikenal: ' . $c['mode']];
}

/* ---------- SMTP ---------- */
function smtp_baca($fp) {
    $res = '';
    while (($line = fgets($fp, 2048)) !== false) {
        $res .= $line;
        if (!isset($line[3]) || $line[3] !== '-') {
            break;
        }
    }
    return $res;
}

function smtp_cmd($fp, $cmd, array $ok) {
    if ($cmd !== null) {
        fwrite($fp, $cmd . "\r\n");
    }
    $res = smtp_baca($fp);
    if (!in_array((int)substr($res, 0, 3), $ok, true)) {
        $t = trim($res);
        throw new RuntimeException($t !== '' ? $t : 'server SMTP tidak membalas (timeout)');
    }
    return $res;
}

function smtp_cafile() {
    $c = (string)ini_get('openssl.cafile');
    if ($c !== '' && @is_file($c)) {
        return $c;
    }
    foreach (['C:\\xampp\\apache\\bin\\curl-ca-bundle.crt', 'D:\\xampp\\apache\\bin\\curl-ca-bundle.crt',
              'C:\\xampp\\php\\extras\\ssl\\cacert.pem', 'D:\\xampp\\php\\extras\\ssl\\cacert.pem',
              '/etc/ssl/certs/ca-certificates.crt'] as $p) {
        if (@is_file($p)) {
            return $p;
        }
    }
    return '';
}

function smtp_kirim($to, $subject, $body, array $c) {
    $fp = null;
    try {
        $ssl = [
            'verify_peer'       => (bool)$c['verify'],
            'verify_peer_name'  => (bool)$c['verify'],
            'allow_self_signed' => !$c['verify'],
            'peer_name'         => $c['host'],
        ];
        if ($c['verify'] && ($ca = smtp_cafile()) !== '') {
            $ssl['cafile'] = $ca;
        }
        $ctx = stream_context_create(['ssl' => $ssl]);

        $remote = ($c['secure'] === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . (int)$c['port'];
        $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            throw new RuntimeException('tidak bisa terhubung ke ' . $c['host'] . ':' . (int)$c['port'] . ' (' . trim($errstr) . ')');
        }
        stream_set_timeout($fp, 15);

        smtp_cmd($fp, null, [220]);
        $host = preg_replace('/[^A-Za-z0-9.\-]/', '', (string)gethostname());
        $host = $host !== '' ? $host : 'localhost';
        smtp_cmd($fp, 'EHLO ' . $host, [250]);

        if ($c['secure'] === 'tls') {
            smtp_cmd($fp, 'STARTTLS', [220]);
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('gagal mengaktifkan TLS (cek opsi periksa sertifikat)');
            }
            smtp_cmd($fp, 'EHLO ' . $host, [250]);
        }

        if ($c['user'] === '' && stripos($c['host'], 'gmail.com') !== false) {
            throw new RuntimeException('Gmail pengirim belum diisi di Pengaturan Email');
        }
        if ($c['user'] !== '') {   // server lokal tanpa login boleh dikosongkan
            smtp_cmd($fp, 'AUTH LOGIN', [334]);
            smtp_cmd($fp, base64_encode($c['user']), [334]);
            try {
                smtp_cmd($fp, base64_encode($c['pass']), [235]);
            } catch (RuntimeException $ex) {
                throw new RuntimeException('login SMTP ditolak (cek Gmail pengirim dan sandi aplikasi)');
            }
        }

        $from = mail_bersih_header($c['from']);
        smtp_cmd($fp, 'MAIL FROM:<' . $from . '>', [250]);
        smtp_cmd($fp, 'RCPT TO:<' . $to . '>', [250, 251]);
        smtp_cmd($fp, 'DATA', [354]);

        $dom = substr(strrchr($from, '@') ?: '@localhost', 1);
        $headers = [
            'Date: ' . date('r'),
            'From: ' . mail_mime($c['from_name']) . ' <' . $from . '>',
            'To: <' . $to . '>',
            'Subject: ' . mail_mime($subject),
            'Message-ID: <' . bin2hex(random_bytes(8)) . '@' . $dom . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        $data = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n");
        fwrite($fp, $data . ".\r\n");
        smtp_cmd($fp, null, [250]);

        @fwrite($fp, "QUIT\r\n");
        fclose($fp);
        return [true, 'terkirim'];
    } catch (Throwable $t) {
        if (is_resource($fp)) {
            @fclose($fp);
        }
        $m = preg_replace('/\s+/', ' ', $t->getMessage());
        return [false, substr($m, 0, 200)];
    }
}
