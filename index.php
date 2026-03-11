<?php
/**
 * Tauri v2 Icons Generator
 * Generates all required icon sizes and formats for a Tauri v2 application
 * from a single source image (PNG, JPG, WEBP, or SVG).
 */

// ─── Configuration ────────────────────────────────────────────────────────────

define('MAX_UPLOAD_SIZE', 10 * 1024 * 1024); // 10 MB
define('MIN_SOURCE_SIZE', 512);              // Recommended minimum px

/**
 * Tauri v2 required icons with their output paths (relative to src-tauri/icons/)
 * Source: https://v2.tauri.app/reference/config/#appconfig
 */
$TAURI_ICONS = [
    // ── PNG icons ──────────────────────────────────────────────────────────
    ['file' => '32x32.png',          'size' => 32,   'format' => 'png'],
    ['file' => '128x128.png',        'size' => 128,  'format' => 'png'],
    ['file' => '128x128@2x.png',     'size' => 256,  'format' => 'png'],

    // ── Windows ICO ────────────────────────────────────────────────────────
    // (generated from multiple sizes baked into one .ico)
    ['file' => 'icon.ico',           'size' => 256,  'format' => 'ico',
     'ico_sizes' => [16, 24, 32, 48, 64, 128, 256]],

    // ── macOS ICNS ─────────────────────────────────────────────────────────
    // (we generate icon.png as a stand-in; real .icns needs iconutil on macOS)
    ['file' => 'icon.icns',          'size' => 1024, 'format' => 'icns_proxy'],

    // ── Linux / generic PNG ────────────────────────────────────────────────
    ['file' => 'icon.png',           'size' => 512,  'format' => 'png'],

    // ── Square icon (Windows Store / tray) ────────────────────────────────
    ['file' => 'Square30x30Logo.png',  'size' => 30,  'format' => 'png'],
    ['file' => 'Square44x44Logo.png',  'size' => 44,  'format' => 'png'],
    ['file' => 'Square71x71Logo.png',  'size' => 71,  'format' => 'png'],
    ['file' => 'Square89x89Logo.png',  'size' => 89,  'format' => 'png'],
    ['file' => 'Square107x107Logo.png','size' => 107, 'format' => 'png'],
    ['file' => 'Square142x142Logo.png','size' => 142, 'format' => 'png'],
    ['file' => 'Square150x150Logo.png','size' => 150, 'format' => 'png'],
    ['file' => 'Square284x284Logo.png','size' => 284, 'format' => 'png'],
    ['file' => 'Square310x310Logo.png','size' => 310, 'format' => 'png'],

    // ── StoreLogo ─────────────────────────────────────────────────────────
    ['file' => 'StoreLogo.png',       'size' => 50,  'format' => 'png'],
];

// ─── Helpers ──────────────────────────────────────────────────────────────────

function error_response(string $message, int $code = 400): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode(['error' => $message]);
    exit;
}

function success_response(array $data): void {
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

/**
 * Resize a GD image to $size × $size with high-quality resampling,
 * preserving transparency.
 */
function resize_gd(\GdImage $src, int $size): \GdImage {
    $dst = imagecreatetruecolor($size, $size);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
    imagefilledrectangle($dst, 0, 0, $size, $size, $transparent);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $size, $size,
        imagesx($src), imagesy($src));
    return $dst;
}

/**
 * Build a minimal ICO file from an array of GD images.
 * Each image must be a square GD true-colour image.
 */
function build_ico(array $gdImages): string {
    $count  = count($gdImages);
    $header = pack('vvv', 0, 1, $count); // reserved, type=1 (ICO), count

    $images = [];
    foreach ($gdImages as $img) {
        ob_start();
        imagepng($img);
        $png = ob_get_clean();
        $images[] = $png;
    }

    // ICO directory entries (16 bytes each)
    $dataOffset = 6 + $count * 16;
    $directory  = '';
    foreach ($images as $i => $png) {
        $size = imagesx($gdImages[$i]);  // width == height
        $w    = $size >= 256 ? 0 : $size; // 0 = 256 in ICO spec
        $h    = $w;
        $len  = strlen($png);
        $directory .= pack('CCCCvvVV',
            $w, $h,
            0,   // color count (0 = truecolor)
            0,   // reserved
            1,   // color planes
            32,  // bits per pixel
            $len,
            $dataOffset
        );
        $dataOffset += $len;
    }

    return $header . $directory . implode('', $images);
}

/**
 * Load an uploaded file into a GD image, supporting PNG, JPG, WEBP, GIF.
 * SVG is rasterised via Imagick if available, otherwise returns an error.
 */
function load_source_image(string $tmpPath, string $mimeType): \GdImage {
    switch ($mimeType) {
        case 'image/png':
            $img = @imagecreatefrompng($tmpPath);
            break;
        case 'image/jpeg':
            $img = @imagecreatefromjpeg($tmpPath);
            break;
        case 'image/webp':
            $img = @imagecreatefromwebp($tmpPath);
            break;
        case 'image/gif':
            $img = @imagecreatefromgif($tmpPath);
            break;
        case 'image/svg+xml':
            if (!extension_loaded('imagick')) {
                error_response('SVG support requires the Imagick PHP extension. Please upload a PNG/JPG/WEBP instead, or install Imagick on the server.');
            }
            try {
                $im = new \Imagick();
                $im->setBackgroundColor(new \ImagickPixel('transparent'));
                $im->readImage($tmpPath);
                $im->setImageFormat('png32');
                $im->resizeImage(1024, 1024, \Imagick::FILTER_LANCZOS, 1, true);
                $pngData = $im->getImageBlob();
                $img = imagecreatefromstring($pngData);
            } catch (\Exception $e) {
                error_response('Failed to rasterise SVG: ' . $e->getMessage());
            }
            break;
        default:
            error_response('Unsupported image type: ' . $mimeType);
    }

    if (!$img) {
        error_response('Failed to load image. Please upload a valid image file.');
    }

    // Normalise to true-colour with alpha
    $w = imagesx($img);
    $h = imagesy($img);
    $norm = imagecreatetruecolor($w, $h);
    imagealphablending($norm, false);
    imagesavealpha($norm, true);
    $t = imagecolorallocatealpha($norm, 0, 0, 0, 127);
    imagefilledrectangle($norm, 0, 0, $w, $h, $t);
    imagecopy($norm, $img, 0, 0, 0, 0, $w, $h);
    imagedestroy($img);

    return $norm;
}

// ─── Request Router ───────────────────────────────────────────────────────────

$action = $_GET['action'] ?? '';

// ── POST /generate ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'generate') {

    if (empty($_FILES['icon']) || $_FILES['icon']['error'] !== UPLOAD_ERR_OK) {
        $uploadErrors = [
            UPLOAD_ERR_INI_SIZE   => 'File exceeds server upload limit.',
            UPLOAD_ERR_FORM_SIZE  => 'File exceeds form size limit.',
            UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded.',
            UPLOAD_ERR_NO_FILE    => 'No file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
            UPLOAD_ERR_EXTENSION  => 'A PHP extension stopped the file upload.',
        ];
        $code = $_FILES['icon']['error'] ?? UPLOAD_ERR_NO_FILE;
        error_response($uploadErrors[$code] ?? 'Unknown upload error.');
    }

    $file     = $_FILES['icon'];
    $tmpPath  = $file['tmp_name'];
    $fileSize = $file['size'];

    if ($fileSize > MAX_UPLOAD_SIZE) {
        error_response('File too large. Maximum allowed size is 10 MB.');
    }

    // Detect MIME from actual bytes, not the browser-supplied type
    $finfo    = new \finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($tmpPath);

    // Map SVG (finfo returns text/html or text/plain for some SVGs)
    if (str_contains(strtolower(file_get_contents($tmpPath, false, null, 0, 512)), '<svg')) {
        $mimeType = 'image/svg+xml';
    }

    $allowed = ['image/png','image/jpeg','image/webp','image/gif','image/svg+xml'];
    if (!in_array($mimeType, $allowed, true)) {
        error_response('Unsupported file type. Please upload PNG, JPG, WEBP, GIF, or SVG.');
    }

    // Load source
    $source = load_source_image($tmpPath, $mimeType);
    $srcW   = imagesx($source);
    $srcH   = imagesy($source);

    if ($srcW < MIN_SOURCE_SIZE || $srcH < MIN_SOURCE_SIZE) {
        // Allow but warn — don't block
        // (small icons still useful for quick tests)
    }

    // ── Build ZIP ──────────────────────────────────────────────────────────
    global $TAURI_ICONS;

    $zipFile = tempnam(sys_get_temp_dir(), 'tauri_icons_') . '.zip';
    $zip     = new \ZipArchive();
    if ($zip->open($zipFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
        error_response('Failed to create ZIP archive on server.', 500);
    }

    $generated = [];
    $warnings  = [];

    foreach ($TAURI_ICONS as $icon) {
        $size   = $icon['size'];
        $format = $icon['format'];
        $file   = $icon['file'];

        try {
            switch ($format) {
                // ── Plain PNG ───────────────────────────────────────────
                case 'png':
                    $resized = resize_gd($source, $size);
                    ob_start();
                    imagepng($resized, null, 9);
                    $data = ob_get_clean();
                    imagedestroy($resized);
                    $zip->addFromString("icons/{$file}", $data);
                    $generated[] = ['file' => $file, 'size' => $size, 'format' => 'PNG', 'bytes' => strlen($data)];
                    break;

                // ── ICO (multi-size) ────────────────────────────────────
                case 'ico':
                    $icoImages = [];
                    foreach ($icon['ico_sizes'] as $icoSize) {
                        $icoImages[] = resize_gd($source, $icoSize);
                    }
                    $icoData = build_ico($icoImages);
                    foreach ($icoImages as $im) { imagedestroy($im); }
                    $zip->addFromString("icons/{$file}", $icoData);
                    $generated[] = ['file' => $file, 'size' => implode(', ', $icon['ico_sizes']), 'format' => 'ICO', 'bytes' => strlen($icoData)];
                    break;

                // ── ICNS proxy – output a high-res PNG with note ─────────
                case 'icns_proxy':
                    $resized = resize_gd($source, $size);
                    ob_start();
                    imagepng($resized, null, 9);
                    $data = ob_get_clean();
                    imagedestroy($resized);
                    // Save as PNG with .icns name — Tauri CLI will convert on macOS
                    $zip->addFromString("icons/{$file}", $data);
                    $generated[] = ['file' => $file, 'size' => $size, 'format' => 'ICNS (PNG proxy)', 'bytes' => strlen($data)];
                    $warnings[]  = 'icon.icns: A 1024×1024 PNG proxy was generated. On macOS, run `iconutil` or use the Tauri CLI (`tauri icon`) to produce a native .icns from this PNG.';
                    break;
            }
        } catch (\Throwable $e) {
            $warnings[] = "Skipped {$file}: " . $e->getMessage();
        }
    }

    imagedestroy($source);

    // Add a README
    $readmeLines = [
        '# Tauri v2 Icons',
        '',
        'Generated by Tauri v2 Icons Generator (PHP)',
        'Date: ' . date('Y-m-d H:i:s T'),
        '',
        '## Usage',
        '',
        'Copy the `icons/` folder into your `src-tauri/` directory.',
        '',
        '## Generated Files',
        '',
    ];
    foreach ($generated as $g) {
        $kb = number_format($g['bytes'] / 1024, 1);
        $readmeLines[] = "- {$g['file']} ({$g['format']}, {$g['size']}px, {$kb} KB)";
    }
    if ($warnings) {
        $readmeLines[] = '';
        $readmeLines[] = '## Notes';
        $readmeLines[] = '';
        foreach ($warnings as $w) {
            $readmeLines[] = "- $w";
        }
    }
    $readmeLines[] = '';
    $readmeLines[] = '## icon.icns on macOS';
    $readmeLines[] = '';
    $readmeLines[] = 'Run `tauri icon <your-source.png>` from the Tauri CLI to generate a proper .icns.';
    $readmeLines[] = 'Or use: https://github.com/tauri-apps/tauri/tree/dev/tooling/cli';
    $zip->addFromString('README.md', implode("\n", $readmeLines));

    $zip->close();

    // Stream ZIP
    $zipSize = filesize($zipFile);
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="tauri-v2-icons.zip"');
    header('Content-Length: ' . $zipSize);
    header('X-Generated-Count: ' . count($generated));
    readfile($zipFile);
    unlink($zipFile);
    exit;
}

// ── GET /info ───────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'info') {
    global $TAURI_ICONS;
    $list = array_map(fn($i) => [
        'file'   => $i['file'],
        'format' => strtoupper($i['format'] === 'icns_proxy' ? 'icns' : $i['format']),
        'size'   => $i['format'] === 'ico'
                        ? implode(', ', $i['ico_sizes']) . ' (multi)'
                        : $i['size'] . 'px',
    ], $TAURI_ICONS);
    success_response(['icons' => $list, 'total' => count($list)]);
}

// ── Fallback – serve the HTML UI ─────────────────────────────────────────────

?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width,initial-scale=1"/>
<title>Tauri v2 Icons Generator</title>
<link rel="preconnect" href="https://fonts.googleapis.com"/>
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
<link href="https://fonts.googleapis.com/css2?family=Space+Mono:ital,wght@0,400;0,700;1,400&family=Syne:wght@400;600;700;800&display=swap" rel="stylesheet"/>
<style>
  /* ── Reset & Base ─────────────────────────────────────────────────────── */
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

  :root {
    --bg:        #0b0c10;
    --surface:   #131519;
    --border:    #1e2128;
    --accent:    #ffc247;
    --accent2:   #ff7849;
    --muted:     #4a5160;
    --text:      #e8eaf0;
    --subtext:   #8b909e;
    --success:   #4ade80;
    --error:     #f87171;
    --radius:    10px;
    --font-body: 'Syne', sans-serif;
    --font-mono: 'Space Mono', monospace;
  }

  html { font-size: 16px; scroll-behavior: smooth; }

  body {
    background: var(--bg);
    color: var(--text);
    font-family: var(--font-body);
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 3rem 1.25rem 5rem;
    line-height: 1.6;
    /* subtle grain */
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='200' height='200'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.75' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='200' height='200' filter='url(%23n)' opacity='0.04'/%3E%3C/svg%3E");
  }

  /* ── Layout ───────────────────────────────────────────────────────────── */
  .wrap { width: 100%; max-width: 760px; }

  /* ── Header ───────────────────────────────────────────────────────────── */
  header { text-align: center; margin-bottom: 3rem; }

  .logo-badge {
    display: inline-flex;
    align-items: center;
    gap: .55rem;
    background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 100%);
    color: #0b0c10;
    font-family: var(--font-mono);
    font-size: .72rem;
    font-weight: 700;
    letter-spacing: .12em;
    text-transform: uppercase;
    padding: .3rem .85rem;
    border-radius: 999px;
    margin-bottom: 1.2rem;
  }
  .logo-badge svg { width: 14px; height: 14px; flex-shrink: 0; }

  h1 {
    font-size: clamp(2rem, 5vw, 3.2rem);
    font-weight: 800;
    letter-spacing: -.03em;
    line-height: 1.1;
    margin-bottom: .6rem;
  }
  h1 span {
    background: linear-gradient(90deg, var(--accent), var(--accent2));
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
  }

  .subtitle {
    color: var(--subtext);
    font-size: 1.05rem;
    max-width: 480px;
    margin: 0 auto;
  }

  /* ── Card ─────────────────────────────────────────────────────────────── */
  .card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: calc(var(--radius) * 1.6);
    padding: 2.25rem;
    margin-bottom: 1.5rem;
  }

  /* ── Drop Zone ────────────────────────────────────────────────────────── */
  #drop-zone {
    border: 2px dashed var(--border);
    border-radius: var(--radius);
    padding: 3rem 2rem;
    text-align: center;
    cursor: pointer;
    transition: border-color .2s, background .2s;
    position: relative;
    overflow: hidden;
  }
  #drop-zone:hover, #drop-zone.drag-over {
    border-color: var(--accent);
    background: rgba(255,194,71,.04);
  }
  #drop-zone input[type=file] {
    position: absolute; inset: 0; opacity: 0; cursor: pointer; width: 100%; height: 100%;
  }

  .drop-icon {
    width: 56px; height: 56px;
    margin: 0 auto 1rem;
    background: linear-gradient(135deg, var(--accent), var(--accent2));
    border-radius: 14px;
    display: flex; align-items: center; justify-content: center;
  }
  .drop-icon svg { width: 28px; height: 28px; color: #0b0c10; }

  .drop-title { font-size: 1.1rem; font-weight: 700; margin-bottom: .35rem; }
  .drop-sub   { font-size: .88rem; color: var(--subtext); }

  /* ── Preview ──────────────────────────────────────────────────────────── */
  #preview-area {
    display: none;
    align-items: center;
    gap: 1.25rem;
    padding: 1rem 0 0;
  }
  #preview-area.visible { display: flex; }

  #preview-img {
    width: 72px; height: 72px;
    object-fit: contain;
    border-radius: 10px;
    background: repeating-conic-gradient(#1a1d24 0% 25%, #131519 0% 50%) 0 0 / 12px 12px;
    border: 1px solid var(--border);
    flex-shrink: 0;
  }
  .preview-meta { flex: 1; min-width: 0; }
  .preview-name {
    font-weight: 700; font-size: .95rem;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
  }
  .preview-info { font-size: .82rem; color: var(--subtext); margin-top: .2rem; }

  .clear-btn {
    background: none; border: 1px solid var(--border);
    border-radius: 8px; padding: .45rem .85rem;
    color: var(--subtext); cursor: pointer; font-family: var(--font-body);
    font-size: .82rem; transition: border-color .15s, color .15s;
  }
  .clear-btn:hover { border-color: var(--error); color: var(--error); }

  /* ── Generate Button ──────────────────────────────────────────────────── */
  #generate-btn {
    width: 100%;
    margin-top: 1.5rem;
    padding: 1rem;
    border: none;
    border-radius: var(--radius);
    background: linear-gradient(135deg, var(--accent) 0%, var(--accent2) 100%);
    color: #0b0c10;
    font-family: var(--font-body);
    font-size: 1rem;
    font-weight: 700;
    letter-spacing: .02em;
    cursor: pointer;
    transition: opacity .15s, transform .1s;
    display: flex; align-items: center; justify-content: center; gap: .6rem;
  }
  #generate-btn:disabled { opacity: .45; cursor: not-allowed; }
  #generate-btn:not(:disabled):hover { opacity: .9; }
  #generate-btn:not(:disabled):active { transform: scale(.99); }

  /* ── Status ───────────────────────────────────────────────────────────── */
  #status {
    display: none;
    margin-top: 1rem;
    padding: .9rem 1.1rem;
    border-radius: var(--radius);
    font-size: .9rem;
    font-weight: 600;
    align-items: center;
    gap: .6rem;
  }
  #status.visible    { display: flex; }
  #status.processing { background: rgba(255,194,71,.1);  border: 1px solid rgba(255,194,71,.3); color: var(--accent); }
  #status.success    { background: rgba(74,222,128,.1);  border: 1px solid rgba(74,222,128,.3); color: var(--success); }
  #status.error      { background: rgba(248,113,113,.1); border: 1px solid rgba(248,113,113,.3); color: var(--error); }

  /* ── Spinner ──────────────────────────────────────────────────────────── */
  .spinner {
    width: 18px; height: 18px; flex-shrink: 0;
    border: 2px solid currentColor; border-top-color: transparent;
    border-radius: 50%;
    animation: spin .7s linear infinite;
  }
  @keyframes spin { to { transform: rotate(360deg); } }

  /* ── Icons Table ──────────────────────────────────────────────────────── */
  .section-title {
    font-size: .7rem;
    font-family: var(--font-mono);
    letter-spacing: .15em;
    text-transform: uppercase;
    color: var(--muted);
    margin-bottom: 1rem;
  }

  .icons-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: .6rem;
  }

  .icon-item {
    background: var(--bg);
    border: 1px solid var(--border);
    border-radius: 8px;
    padding: .65rem .85rem;
    display: flex;
    align-items: center;
    gap: .6rem;
  }

  .icon-dot {
    width: 8px; height: 8px; flex-shrink: 0;
    border-radius: 50%;
    background: var(--muted);
  }
  .icon-dot.png  { background: #60a5fa; }
  .icon-dot.ico  { background: var(--accent); }
  .icon-dot.icns { background: var(--accent2); }

  .icon-filename {
    font-family: var(--font-mono);
    font-size: .75rem;
    color: var(--text);
    flex: 1;
    min-width: 0;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
  .icon-size-badge {
    font-family: var(--font-mono);
    font-size: .68rem;
    color: var(--muted);
    white-space: nowrap;
  }

  /* ── Footer ───────────────────────────────────────────────────────────── */
  footer {
    margin-top: 3rem;
    text-align: center;
    color: var(--muted);
    font-size: .8rem;
    font-family: var(--font-mono);
  }
  footer a { color: var(--subtext); text-decoration: none; }
  footer a:hover { color: var(--accent); }

  /* ── Responsive ───────────────────────────────────────────────────────── */
  @media (max-width: 540px) {
    .card { padding: 1.4rem; }
    .icons-grid { grid-template-columns: 1fr 1fr; }
  }
</style>
</head>
<body>
<div class="wrap">

  <!-- Header -->
  <header>
    <div class="logo-badge">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
        <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
      </svg>
      Tauri v2
    </div>
    <h1>Icons <span>Generator</span></h1>
    <p class="subtitle">Upload one source image and get all the icons your Tauri v2 app needs — PNG, ICO, ICNS — packed in a ready-to-use ZIP.</p>
  </header>

  <!-- Upload Card -->
  <div class="card">
    <div id="drop-zone" role="button" aria-label="Upload image">
      <input type="file" id="file-input" accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml" aria-label="Choose image file"/>
      <div class="drop-icon">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
          <polyline points="17 8 12 3 7 8"/>
          <line x1="12" y1="3" x2="12" y2="15"/>
        </svg>
      </div>
      <div class="drop-title">Drop your icon here</div>
      <div class="drop-sub">PNG, JPG, WEBP, GIF, SVG · Max 10 MB · 512 × 512 px recommended</div>
    </div>

    <!-- Preview -->
    <div id="preview-area">
      <img id="preview-img" src="" alt="Preview"/>
      <div class="preview-meta">
        <div class="preview-name" id="preview-name">—</div>
        <div class="preview-info" id="preview-info">—</div>
      </div>
      <button class="clear-btn" id="clear-btn" type="button">✕ Remove</button>
    </div>

    <!-- Generate -->
    <button id="generate-btn" type="button" disabled>
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/>
      </svg>
      Generate Icons ZIP
    </button>

    <!-- Status -->
    <div id="status"></div>
  </div>

  <!-- Icons List -->
  <div class="card">
    <div class="section-title">Generated icon manifest (<?= count($TAURI_ICONS) ?> files)</div>
    <div class="icons-grid" id="icons-grid">
      <?php foreach ($TAURI_ICONS as $icon):
        $fmt = $icon['format'] === 'icns_proxy' ? 'icns' : $icon['format'];
        $sizeLabel = $fmt === 'ico'
            ? implode(', ', $icon['ico_sizes'])
            : $icon['size'] . 'px';
      ?>
      <div class="icon-item">
        <div class="icon-dot <?= htmlspecialchars($fmt) ?>"></div>
        <span class="icon-filename"><?= htmlspecialchars($icon['file']) ?></span>
        <span class="icon-size-badge"><?= htmlspecialchars($sizeLabel) ?></span>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Footer -->
  <footer>
    <p>PHP · GD · ZipArchive &nbsp;·&nbsp; <a href="https://v2.tauri.app/reference/config/#appconfig" target="_blank" rel="noopener">Tauri v2 Docs ↗</a></p>
  </footer>

</div>

<script>
(function() {
  const dropZone   = document.getElementById('drop-zone');
  const fileInput  = document.getElementById('file-input');
  const previewArea= document.getElementById('preview-area');
  const previewImg = document.getElementById('preview-img');
  const previewName= document.getElementById('preview-name');
  const previewInfo= document.getElementById('preview-info');
  const clearBtn   = document.getElementById('clear-btn');
  const genBtn     = document.getElementById('generate-btn');
  const status     = document.getElementById('status');

  let currentFile = null;

  // ── Drag & drop ──────────────────────────────────────────────────────────
  dropZone.addEventListener('dragover', e => { e.preventDefault(); dropZone.classList.add('drag-over'); });
  dropZone.addEventListener('dragleave', () => dropZone.classList.remove('drag-over'));
  dropZone.addEventListener('drop', e => {
    e.preventDefault();
    dropZone.classList.remove('drag-over');
    const file = e.dataTransfer?.files?.[0];
    if (file) handleFile(file);
  });

  fileInput.addEventListener('change', () => {
    if (fileInput.files[0]) handleFile(fileInput.files[0]);
  });

  clearBtn.addEventListener('click', clearFile);

  function handleFile(file) {
    clearStatus();
    if (file.size > 10 * 1024 * 1024) { showStatus('error', 'File exceeds 10 MB limit.'); return; }

    currentFile = file;
    const url = URL.createObjectURL(file);
    previewImg.src = url;

    // Dimensions
    const img = new Image();
    img.onload = () => {
      const dim = `${img.naturalWidth} × ${img.naturalHeight} px`;
      const kb  = (file.size / 1024).toFixed(1);
      previewInfo.textContent = `${dim} · ${kb} KB · ${file.type || 'unknown'}`;
      if (img.naturalWidth < 512 || img.naturalHeight < 512) {
        showStatus('processing', '⚠ Source is smaller than 512×512 px — upscaling may reduce quality.');
      }
    };
    img.src = url;

    previewName.textContent = file.name;
    previewArea.classList.add('visible');
    dropZone.querySelector('input').value = '';
    genBtn.disabled = false;
  }

  function clearFile() {
    currentFile = null;
    previewImg.src = '';
    previewArea.classList.remove('visible');
    genBtn.disabled = true;
    clearStatus();
  }

  // ── Generate ─────────────────────────────────────────────────────────────
  genBtn.addEventListener('click', async () => {
    if (!currentFile) return;

    genBtn.disabled = true;
    showStatus('processing', '<div class="spinner"></div> Generating icons…');

    const form = new FormData();
    form.append('icon', currentFile);

    try {
      const res = await fetch('?action=generate', { method: 'POST', body: form });

      if (!res.ok) {
        let msg = `Server error ${res.status}`;
        try { const j = await res.json(); msg = j.error || msg; } catch {}
        showStatus('error', '✕ ' + msg);
        genBtn.disabled = false;
        return;
      }

      // Trigger download
      const blob  = await res.blob();
      const count = res.headers.get('X-Generated-Count') || '?';
      const a     = document.createElement('a');
      a.href     = URL.createObjectURL(blob);
      a.download = 'tauri-v2-icons.zip';
      document.body.appendChild(a);
      a.click();
      a.remove();

      showStatus('success', `✓ ${count} icons generated — ZIP download started!`);
    } catch (err) {
      showStatus('error', '✕ Network error: ' + err.message);
    } finally {
      genBtn.disabled = false;
    }
  });

  // ── Helpers ───────────────────────────────────────────────────────────────
  function showStatus(type, html) {
    status.className = 'visible ' + type;
    status.innerHTML = html;
  }
  function clearStatus() {
    status.className = '';
    status.innerHTML = '';
  }
})();
</script>
</body>
</html>