<?php
set_time_limit(70);
header('Content-Type: application/json; charset=utf-8');

/**
 * Kirim response JSON terstruktur dan hentikan eksekusi.
 *
 * @param int                  $statusCode
 * @param array<string, mixed> $payload
 */
function send_json_response(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/../auth/cek_login.php';

// 1. Pastikan hanya role driver yang boleh menggunakan fitur Scan Struk
if (($_SESSION['user_role'] ?? '') !== 'driver') {
    send_json_response(403, [
        'status'  => 'error',
        'message' => 'Akses ditolak: fitur Scan Struk hanya tersedia untuk akun Driver.',
    ]);
}

// 2. Pastikan method POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(405, [
        'status'  => 'error',
        'message' => 'Metode permintaan tidak diizinkan.',
    ]);
}

// 3. Validasi token CSRF
$csrfToken = (string) ($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
    send_json_response(403, [
        'status'  => 'error',
        'message' => 'Sesi formulir tidak valid. Silakan muat ulang halaman lalu coba lagi.',
    ]);
}

// 4. Cek ketersediaan cURL & konfigurasi API Key Gemini
if (!function_exists('curl_init')) {
    send_json_response(500, [
        'status'  => 'error',
        'message' => 'Ekstensi PHP cURL tidak aktif di server.',
    ]);
}

if (!file_exists(__DIR__ . '/../config/secret.php')) {
    send_json_response(500, [
        'status'  => 'error',
        'message' => 'File config/secret.php belum tersedia. Salin dari config/secret.example.php lalu isi API Key Gemini Anda.',
    ]);
}

require_once __DIR__ . '/../config/secret.php';

// Terima kunci dengan awalan apa pun (AQ., AIza, dll.); tolak hanya jika kosong atau masih placeholder
$apiKey = defined('GEMINI_API_KEY') ? trim((string) GEMINI_API_KEY) : '';
if ($apiKey === '' || $apiKey === 'ISI_API_KEY_GEMINI_ANDA_DI_SINI') {
    send_json_response(500, [
        'status'  => 'error',
        'message' => 'API Key Gemini belum diisi. Silakan masukkan GEMINI_API_KEY asli di file config/secret.php.',
    ]);
}

$geminiModel = (defined('GEMINI_MODEL') && trim((string) GEMINI_MODEL) !== '')
    ? trim((string) GEMINI_MODEL)
    : 'gemini-2.5-flash';

// 5. Validasi file gambar struk (maks. 4 MB, MIME valid via finfo)
if (!isset($_FILES['struk']) || !is_array($_FILES['struk'])) {
    send_json_response(400, [
        'status'  => 'error',
        'message' => 'File gambar struk tidak ditemukan.',
    ]);
}

$fileInfo  = $_FILES['struk'];
$uploadErr = (int) ($fileInfo['error'] ?? UPLOAD_ERR_NO_FILE);

if ($uploadErr !== UPLOAD_ERR_OK) {
    $errMsg = ($uploadErr === UPLOAD_ERR_INI_SIZE || $uploadErr === UPLOAD_ERR_FORM_SIZE)
        ? 'Ukuran file gambar terlalu besar (maksimal 4 MB).'
        : 'Gagal mengunggah gambar struk. Silakan coba lagi.';
    send_json_response(400, [
        'status'  => 'error',
        'message' => $errMsg,
    ]);
}

$tmpPath  = (string) ($fileInfo['tmp_name'] ?? '');
$fileSize = (int) ($fileInfo['size'] ?? 0);

if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
    send_json_response(400, [
        'status'  => 'error',
        'message' => 'File unggahan tidak valid.',
    ]);
}

$maxBytes = 4 * 1024 * 1024;
if ($fileSize <= 0 || $fileSize > $maxBytes) {
    send_json_response(400, [
        'status'  => 'error',
        'message' => 'Ukuran gambar struk maksimal 4 MB.',
    ]);
}

$finfo    = new finfo(FILEINFO_MIME_TYPE);
$mimeType = (string) $finfo->file($tmpPath);
$allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];

if (!in_array($mimeType, $allowedMimes, true)) {
    send_json_response(400, [
        'status'  => 'error',
        'message' => 'Format gambar tidak didukung. Gunakan JPG, PNG, atau WEBP.',
    ]);
}

$rawImageBytes = file_get_contents($tmpPath);
if ($rawImageBytes === false || $rawImageBytes === '') {
    send_json_response(500, [
        'status'  => 'error',
        'message' => 'Gagal membaca isi gambar struk.',
    ]);
}
$base64Image = base64_encode($rawImageBytes);

// 6. Ambil daftar kategori pengeluaran aktual dari database
try {
    $stmtKat = $pdo->prepare(
        "SELECT id, nama_kategori FROM categories WHERE jenis = 'pengeluaran' ORDER BY id ASC"
    );
    $stmtKat->execute();
    $kategoriPengeluaran = $stmtKat->fetchAll();
} catch (PDOException $ex) {
    send_json_response(500, [
        'status'  => 'error',
        'message' => 'Gagal memuat daftar kategori pengeluaran dari database.',
    ]);
}

if (empty($kategoriPengeluaran)) {
    send_json_response(500, [
        'status'  => 'error',
        'message' => 'Daftar kategori pengeluaran belum tersedia di database.',
    ]);
}

$validCategoryMap   = [];
$fallbackCategoryId = (int) $kategoriPengeluaran[0]['id'];
$kategoriPromptList = [];

foreach ($kategoriPengeluaran as $kat) {
    $kid   = (int) $kat['id'];
    $knama = (string) $kat['nama_kategori'];
    $validCategoryMap[$kid] = $knama;
    $kategoriPromptList[]   = ['id' => $kid, 'nama_kategori' => $knama];

    if (stripos($knama, 'lainnya') !== false) {
        $fallbackCategoryId = $kid;
    }
}

$kategoriJsonStr = json_encode($kategoriPromptList, JSON_UNESCAPED_UNICODE);

// 7. Kirim permintaan ke Gemini REST API via cURL (timeout 25 detik)
$promptText = <<<PROMPT
Kamu adalah asisten pembaca struk pengeluaran untuk driver ojek online di Indonesia (struk SPBU/Pertamina/Shell, warung makan/minum, minimarket, parkir, bengkel/servis motor, pulsa/kuota, dll).

Bacalah gambar struk ini dan kembalikan HANYA objek JSON murni dengan 5 properti berikut:
1. "nominal": integer total akhir yang dibayar (TOTAL / GRAND TOTAL / TOTAL BAYAR, BUKAN uang tunai yang diserahkan dan BUKAN kembalian). Isi 0 jika tidak terbaca.
2. "tanggal": string format "YYYY-MM-DD" jika tanggal transaksi terlihat jelas di struk, atau null jika tidak terbaca/tidak jelas.
3. "category_id": integer "id" kategori pengeluaran yang paling cocok dari daftar berikut: {$kategoriJsonStr}. Jika ragu, pilih id kategori "Lainnya" ({$fallbackCategoryId}).
4. "metode_pembayaran": "non_tunai" jika di struk tertulis QRIS, GoPay, OVO, DANA, ShopeePay, LinkAja, Debit, Kredit, Transfer, atau e-wallet; selain itu isi "tunai".
5. "catatan": string singkat nama tempat atau item utama (maksimal 80 karakter, contoh: "Pertalite SPBU Pertamina", "Makan Warung Padang", "Ganti Oli Bengkel").

Jangan tambahkan teks penjelasan di luar JSON.
PROMPT;

$requestBody = [
    'contents' => [
        [
            'parts' => [
                ['text' => $promptText],
                [
                    'inline_data' => [
                        'mime_type' => $mimeType,
                        'data'      => $base64Image,
                    ],
                ],
            ],
        ],
    ],
    'generationConfig' => [
        'responseMimeType' => 'application/json',
        'temperature'      => 0.1,
    ],
];

$endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/'
    . rawurlencode($geminiModel)
    . ':generateContent';

$ch = curl_init($endpoint);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'X-goog-api-key: ' . $apiKey,
    ],
    CURLOPT_POSTFIELDS     => json_encode($requestBody, JSON_UNESCAPED_UNICODE),
    CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
    CURLOPT_CONNECTTIMEOUT => 15,
    CURLOPT_TIMEOUT        => 60,
    CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1,
]);

$responseRaw = curl_exec($ch);
$curlErrno   = curl_errno($ch);
$curlError   = curl_error($ch);
$httpCode    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

// Helper sanitasi pesan error agar tidak pernah membocorkan isi API Key
$sanitizeErrorText = static function (string $text) use ($apiKey): string {
    $clean = str_replace([$apiKey, rawurlencode($apiKey)], '[REDACTED]', $text);
    $clean = trim((string) (preg_replace('/\s+/', ' ', $clean) ?? $clean));
    if (function_exists('mb_substr')) {
        return mb_substr($clean, 0, 240, 'UTF-8');
    }
    return substr($clean, 0, 240);
};

if ($curlErrno !== 0 || $responseRaw === false) {
    $safeCurlErr = $sanitizeErrorText($curlError !== '' ? $curlError : 'Koneksi gagal tanpa detail tambahan');
    $prefix = ($curlErrno === CURLE_OPERATION_TIMEDOUT)
        ? 'Waktu koneksi ke Gemini API habis'
        : 'Gagal terhubung ke Gemini API';
    send_json_response(502, [
        'status'    => 'error',
        'http_code' => $httpCode,
        'message'   => "{$prefix} [HTTP {$httpCode} | cURL #{$curlErrno}]: {$safeCurlErr}",
    ]);
}

$apiResponse = json_decode((string) $responseRaw, true);

if ($httpCode !== 200 || !is_array($apiResponse)) {
    $rawErrorSummary = '';
    if (is_array($apiResponse) && isset($apiResponse['error']) && is_array($apiResponse['error'])) {
        $errStatus  = trim((string) ($apiResponse['error']['status'] ?? ''));
        $errMessage = trim((string) ($apiResponse['error']['message'] ?? ''));
        if ($errStatus !== '' && $errMessage !== '') {
            $rawErrorSummary = "{$errStatus} - {$errMessage}";
        } elseif ($errMessage !== '') {
            $rawErrorSummary = $errMessage;
        } elseif ($errStatus !== '') {
            $rawErrorSummary = $errStatus;
        }
    }

    if ($rawErrorSummary === '') {
        $snippet = trim(strip_tags((string) $responseRaw));
        $rawErrorSummary = ($snippet !== '')
            ? $snippet
            : 'Respons tidak valid atau kosong dari Gemini API.';
    }

    $detailApi = $sanitizeErrorText($rawErrorSummary);

    if ($httpCode === 429) {
        send_json_response(429, [
            'status'    => 'error',
            'http_code' => $httpCode,
            'message'   => "Kuota Gemini API penuh/habis [HTTP {$httpCode}]: {$detailApi}",
        ]);
    }

    if ($httpCode === 401 || $httpCode === 403) {
        send_json_response(502, [
            'status'    => 'error',
            'http_code' => $httpCode,
            'message'   => "API Key Gemini ditolak [HTTP {$httpCode}]: {$detailApi}",
        ]);
    }

    send_json_response(502, [
        'status'    => 'error',
        'http_code' => $httpCode,
        'message'   => "Gemini API gagal memproses gambar [HTTP {$httpCode}]: {$detailApi}",
    ]);
}

// 8. Ekstrak & validasi ulang hasil JSON dari Gemini
$rawText = (string) ($apiResponse['candidates'][0]['content']['parts'][0]['text'] ?? '');
$rawText = trim($rawText);

// Bersihkan markdown code fence jika sesekali tetap dikirim
if (strpos($rawText, '```') === 0) {
    $rawText = preg_replace('/^```(?:json)?\s*/i', '', $rawText);
    $rawText = preg_replace('/\s*```$/', '', (string) $rawText);
    $rawText = trim((string) $rawText);
}

$parsed = json_decode($rawText, true);
if (!is_array($parsed)) {
    send_json_response(422, [
        'status'  => 'error',
        'message' => 'Struk kurang jelas atau tidak dapat dibaca otomatis. Coba foto lebih dekat & terang, atau isi manual.',
    ]);
}

// Validasi nominal
$nominalRaw = $parsed['nominal'] ?? 0;
if (is_string($nominalRaw)) {
    $digitsOnly = preg_replace('/[^\d]/', '', $nominalRaw);
    $nominalVal = ($digitsOnly !== null && $digitsOnly !== '') ? (int) $digitsOnly : 0;
} else {
    $nominalVal = (int) round((float) $nominalRaw);
}
if ($nominalVal < 0 || $nominalVal > 2000000000) {
    $nominalVal = 0;
}

// Validasi tanggal (YYYY-MM-DD atau null)
$tanggalVal = null;
if (!empty($parsed['tanggal']) && is_string($parsed['tanggal'])) {
    $tglCand = trim($parsed['tanggal']);
    $dtObj   = DateTime::createFromFormat('!Y-m-d', $tglCand);
    if ($dtObj && $dtObj->format('Y-m-d') === $tglCand) {
        $tanggalVal = $tglCand;
    }
}

// Validasi category_id (harus eksis di tabel categories pengeluaran)
$rawCatId   = isset($parsed['category_id']) ? (int) $parsed['category_id'] : 0;
$categoryId = isset($validCategoryMap[$rawCatId]) ? $rawCatId : $fallbackCategoryId;

// Validasi metode_pembayaran
$rawMetode        = strtolower(trim((string) ($parsed['metode_pembayaran'] ?? 'tunai')));
$metodePembayaran = ($rawMetode === 'non_tunai') ? 'non_tunai' : 'tunai';

// Validasi catatan (maks. 80 karakter)
$catatanVal = trim((string) ($parsed['catatan'] ?? ''));
$catatanVal = preg_replace('/\s+/', ' ', $catatanVal) ?? '';
if (function_exists('mb_substr')) {
    $catatanVal = mb_substr($catatanVal, 0, 80, 'UTF-8');
} else {
    $catatanVal = substr($catatanVal, 0, 80);
}

send_json_response(200, [
    'status' => 'ok',
    'data'   => [
        'nominal'           => $nominalVal,
        'tanggal'           => $tanggalVal,
        'category_id'       => $categoryId,
        'metode_pembayaran' => $metodePembayaran,
        'catatan'           => $catatanVal,
    ],
]);
