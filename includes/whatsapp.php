<?php
/*
 * Pengiriman WhatsApp otomatis lewat layanan gateway (Fonnte).
 * Pengaturan disimpan di database (halaman admin "Pengaturan WA").
 *
 * wa_kirim($nomor, $pesan) -> [bool berhasil, string keterangan]
 */
require_once __DIR__ . '/mailer.php';   // memakai smtp_cafile() untuk sertifikat HTTPS

function wa_url() {
    return defined('WA_API_URL') ? WA_API_URL : 'https://api.fonnte.com/send';
}

function wa_kunci() {
    return ['wa_aktif', 'wa_token'];
}

/** @return array aktif (bool), token (string) */
function wa_cfg() {
    $c = ['aktif' => false, 'token' => ''];
    try {
        $st = db()->prepare("SELECT k, v FROM pengaturan WHERE k IN ('wa_aktif', 'wa_token')");
        $st->execute();
        foreach ($st->fetchAll() as $r) {
            if ($r['k'] === 'wa_aktif') { $c['aktif'] = $r['v'] === '1'; }
            if ($r['k'] === 'wa_token') { $c['token'] = (string)$r['v']; }
        }
    } catch (Throwable $t) {
        error_log('wa_cfg: ' . $t->getMessage());
    }
    return $c;
}

/** Ubah nomor ke format internasional tanpa +, mis. 0853... -> 62853... ; '' bila tidak valid */
function wa_normalisasi($no) {
    $d = preg_replace('/\D+/', '', (string)$no);
    if ($d === '') {
        return '';
    }
    if (substr($d, 0, 2) === '62') {
        // sudah berawalan 62
    } elseif (substr($d, 0, 1) === '0') {
        $d = '62' . substr($d, 1);
    } elseif (substr($d, 0, 1) === '8') {
        $d = '62' . $d;
    } else {
        return '';
    }
    return (strlen($d) >= 10 && strlen($d) <= 15) ? $d : '';
}

/**
 * Kirim satu pesan WhatsApp. Memakai token dari pengaturan; $paksa=true mengabaikan saklar "aktif" (untuk uji).
 */
function wa_kirim($nomor, $pesan, $paksa = false) {
    $c = wa_cfg();
    if (!$paksa && !$c['aktif']) {
        return [false, 'WhatsApp otomatis tidak aktif'];
    }
    if ($c['token'] === '') {
        return [false, 'token WhatsApp belum diisi'];
    }
    $target = wa_normalisasi($nomor);
    if ($target === '') {
        return [false, 'nomor WhatsApp tidak valid'];
    }

    $fields = ['target' => $target, 'message' => (string)$pesan];
    $url = wa_url();
    $body = '';
    $http = 0;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $opt = [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $fields,
            CURLOPT_HTTPHEADER     => ['Authorization: ' . $c['token']],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 25,
        ];
        if (($ca = smtp_cafile()) !== '') {
            $opt[CURLOPT_CAINFO] = $ca;
        }
        curl_setopt_array($ch, $opt);
        $body = curl_exec($ch);
        if ($body === false) {
            $err = preg_replace('/\s+/', ' ', curl_error($ch));
            curl_close($ch);
            return [false, 'tidak bisa terhubung ke layanan WhatsApp (' . substr($err, 0, 120) . ')'];
        }
        $http = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Authorization: " . $c['token'] . "\r\nContent-Type: application/x-www-form-urlencoded\r\n",
                'content'       => http_build_query($fields),
                'timeout'       => 25,
                'ignore_errors' => true,
            ],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false) {
            return [false, 'tidak bisa terhubung ke layanan WhatsApp'];
        }
    }

    $j = json_decode((string)$body, true);
    if (!is_array($j)) {
        return [false, 'balasan layanan WhatsApp tidak dikenali' . ($http ? " (HTTP $http)" : '')];
    }
    $status = $j['status'] ?? ($j['Status'] ?? null);
    if ($status === true || $status === 'true' || $status === 1) {
        return [true, 'terkirim'];
    }
    $alasan = isset($j['reason']) ? (string)$j['reason'] : (isset($j['Reason']) ? (string)$j['Reason'] : 'ditolak layanan');
    return [false, substr(preg_replace('/\s+/', ' ', $alasan), 0, 150)];
}
