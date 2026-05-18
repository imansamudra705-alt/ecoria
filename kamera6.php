<?php
mysqli_report(MYSQLI_REPORT_OFF);

$conn = new mysqli("localhost", "root", "", "smart_waste");
$rows = [];
$error = null;

if ($conn->connect_error) {
    $error = "Koneksi database gagal.";
} else {
    $conn->set_charset("utf8mb4");
    $conn->query("ALTER TABLE monitoring ADD COLUMN IF NOT EXISTS deteksi_sampah VARCHAR(20) NULL");
    $conn->query("ALTER TABLE monitoring ADD COLUMN IF NOT EXISTS analisis_ai TEXT NULL");
    $sql = "SELECT id, visual, jarak, kapasitas, jenis, deteksi_sampah, analisis_ai, waktu FROM monitoring ORDER BY waktu DESC LIMIT 10";
    $result = $conn->query($sql);

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        $result->free();
    } else {
        $error = "Data monitoring belum bisa dibaca.";
    }

    $conn->close();
}

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

function sensor_value($row) {
    foreach (["kapasitas", "jarak"] as $field) {
        if (isset($row[$field]) && $row[$field] !== "" && $row[$field] !== null) {
            return (float)$row[$field];
        }
    }

    return null;
}

function sensor_text($value) {
    if ($value === null) {
        return "-";
    }

    $text = number_format($value, 1, ".", "");
    return rtrim(rtrim($text, "0"), ".") . " cm";
}

function status_info($value) {
    if ($value === null) {
        return ["Belum ada data", "muted"];
    }

    if ($value < 10) {
        return ["Penuh", "danger"];
    }

    return ["Kosong", "ok"];
}

function jenis_info($jenis) {
    $value = trim((string)($jenis ?? ""));
    $normalized = strtolower($value);

    if ($normalized === "organik") {
        return ["Organik", "organic"];
    }

    if ($normalized === "anorganik" || $normalized === "anorganic") {
        return ["Anorganik", "anorganic"];
    }

    if ($normalized === "tidak ada sampah") {
        return ["Kosong", "ok"];
    }

    if ($normalized === "kosong") {
        return ["Kosong", "ok"];
    }

    return ["Belum discan", "muted"];
}

function sampah_presence_info($row) {
    $value = strtolower(trim((string)($row["deteksi_sampah"] ?? "")));

    if ($value === "ada sampah") {
        return ["Ada Sampah", "danger"];
    }

    if ($value === "tidak ada sampah") {
        return ["Tidak Ada Sampah", "ok"];
    }

    $jenis = strtolower(trim((string)($row["jenis"] ?? "")));
    if ($jenis === "organik" || $jenis === "anorganik" || $jenis === "anorganic") {
        return ["Ada Sampah", "danger"];
    }

    return ["Belum dicek", "muted"];
}

function clean_local_path($path) {
    $path = trim((string)$path);
    $path = str_replace(["\\", "\0"], ["/", ""], $path);
    $path = preg_replace("#/+#", "/", $path);
    $path = ltrim($path, "/");

    if ($path === "" || stripos($path, "tidak ada foto") !== false || strpos($path, "..") !== false) {
        return "";
    }

    return $path;
}

function browser_path($path) {
    $parts = explode("/", $path);
    $parts = array_map("rawurlencode", $parts);
    return implode("/", $parts);
}

function find_image($visual) {
    $raw = clean_local_path($visual);

    if ($raw === "") {
        return ["src" => null, "label" => "Belum ada foto"];
    }

    $base = basename($raw);
    $candidates = array_unique([
        $raw,
        $base,
        "uploads/" . $base,
        "photo/" . $base,
    ]);

    foreach ($candidates as $candidate) {
        $local = __DIR__ . DIRECTORY_SEPARATOR . str_replace("/", DIRECTORY_SEPARATOR, $candidate);
        if (is_file($local)) {
            return ["src" => browser_path($candidate), "label" => $base];
        }
    }

    return ["src" => null, "label" => $base . " tidak ditemukan"];
}

$latestTime = $rows[0]["waktu"] ?? "-";
$latestJenis = $rows[0]["jenis"] ?? "";
$photoCount = 0;
foreach ($rows as $row) {
    if (find_image($row["visual"] ?? "")["src"]) {
        $photoCount++;
    }
}
$latestSensorValue = count($rows) > 0 ? sensor_value($rows[0]) : null;
[$latestJenisText, $latestJenisClass] = jenis_info($latestJenis);
[$latestStatusText, $latestStatusClass] = status_info($latestSensorValue);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Waste - Kamera 6</title>
    <style>
        :root {
            --bg: #f4f7f5;
            --panel: #ffffff;
            --text: #17201a;
            --muted: #66736b;
            --line: #dfe7e2;
            --green: #1f8a5b;
            --green-dark: #176846;
            --yellow: #a66800;
            --red: #b42318;
            --blue: #1d4ed8;
            --blue-dark: #173f9f;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            background: var(--bg);
            color: var(--text);
            font-family: "Segoe UI", Tahoma, Arial, sans-serif;
        }

        .page {
            width: min(1180px, calc(100% - 32px));
            margin: 0 auto;
            padding: 28px 0 40px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            gap: 20px;
            align-items: flex-end;
            margin-bottom: 16px;
        }

        h1, h2, h3 { margin: 0; line-height: 1.2; }
        h1 { font-size: 28px; margin-bottom: 6px; }
        h2 { font-size: 20px; margin-bottom: 8px; }
        h3 { font-size: 16px; margin-bottom: 6px; }

        .subtitle, .copy, .message {
            margin: 0;
            color: var(--muted);
            line-height: 1.5;
        }

        .nav {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }

        .nav-button, .button, .delete-button {
            min-height: 40px;
            border-radius: 8px;
            padding: 0 14px;
            font: inherit;
            font-weight: 700;
            cursor: pointer;
        }

        .nav-button {
            border: 1px solid var(--line);
            color: var(--muted);
            background: var(--panel);
        }

        .nav-button.active {
            border-color: var(--green);
            color: #fff;
            background: var(--green);
        }

        .section { display: none; }
        .section.active { display: block; }

        .summary, .info-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 18px;
        }

        .metric, .panel {
            background: var(--panel);
            border: 1px solid var(--line);
            border-radius: 8px;
            padding: 16px;
        }

        .metric-label {
            color: var(--muted);
            font-size: 13px;
            margin-bottom: 6px;
        }

        .metric-value {
            font-size: 20px;
            font-weight: 700;
        }

        .control-layout {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 320px;
            gap: 14px;
            align-items: start;
        }

        .controls {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 14px;
        }

        label {
            display: grid;
            gap: 6px;
            color: var(--muted);
            font-size: 13px;
        }

        input {
            width: 132px;
            height: 40px;
            border: 1px solid var(--line);
            border-radius: 8px;
            padding: 0 10px;
            color: var(--text);
            background: #fff;
            font: inherit;
        }

        .button {
            border: 0;
            color: #fff;
            background: var(--blue);
        }

        .button:hover { background: var(--blue-dark); }
        .button.green { background: var(--green); }
        .button.green:hover { background: var(--green-dark); }
        .button.red { background: var(--red); }
        .button.red:hover { background: #8f1c14; }
        .button.yellow { background: var(--yellow); }
        .button.yellow:hover { background: #845300; }

        .button:disabled, .delete-button:disabled {
            cursor: wait;
            opacity: 0.72;
        }

        .status-line {
            min-height: 22px;
            margin-top: 12px;
            color: var(--muted);
        }

        .status-line.success { color: var(--green-dark); font-weight: 700; }
        .status-line.error { color: var(--red); font-weight: 700; }

        .badge {
            display: inline-flex;
            align-items: center;
            min-height: 28px;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 700;
        }

        .badge.ok, .badge.organic { color: var(--green-dark); background: #dff3e8; }
        .badge.warning, .badge.anorganic { color: var(--yellow); background: #fff2cf; }
        .badge.danger { color: var(--red); background: #ffe1de; }
        .badge.muted { color: var(--muted); background: #eef1ef; }

        .live-status {
            display: grid;
            gap: 10px;
        }

        .distance {
            font-size: 40px;
            line-height: 1;
            font-weight: 800;
        }

        .capture-panel {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            background: var(--panel);
            border: 1px solid var(--line);
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 18px;
        }


        .capture-form {
            display: flex;
            align-items: flex-end;
            gap: 10px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .table-wrap {
            overflow-x: auto;
            background: var(--panel);
            border: 1px solid var(--line);
            border-radius: 8px;
        }

        .monitor-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.65fr) minmax(320px, 0.8fr);
            gap: 14px;
            align-items: start;
        }

        .table-card {
            min-width: 0;
        }

        .table-title {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            align-items: center;
            margin-bottom: 10px;
        }

        .table-title h2 {
            margin: 0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 920px;
        }

        .sensor-table {
            min-width: 0;
        }

        th, td {
            padding: 14px 16px;
            border-bottom: 1px solid var(--line);
            text-align: left;
            vertical-align: middle;
        }

        th {
            background: #e8f2ec;
            color: var(--green-dark);
            font-size: 12px;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        tr:last-child td { border-bottom: 0; }
        .id { width: 72px; font-weight: 700; }

        .thumb {
            width: 150px;
            height: 96px;
            display: block;
            object-fit: cover;
            border: 1px solid var(--line);
            border-radius: 8px;
            background: #eef3ef;
        }

        .no-photo {
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            max-width: 220px;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.35;
        }

        .analysis-cell {
            min-width: 240px;
            max-width: 360px;
            color: var(--text);
            font-size: 13px;
            line-height: 1.45;
        }

        .analysis-cell summary {
            cursor: pointer;
            color: var(--green-dark);
            font-weight: 700;
        }

        .analysis-cell p {
            margin: 8px 0 0;
            color: var(--muted);
        }

        .delete-button {
            border: 1px solid #ffd1cc;
            color: var(--red);
            background: #fff5f4;
            white-space: nowrap;
        }

        .delete-button:hover { background: #ffe1de; }
        .alert, .empty { background: var(--panel); border: 1px solid var(--line); border-radius: 8px; padding: 18px; color: var(--muted); }

        @media (max-width: 780px) {
            .page { width: min(100% - 20px, 1180px); padding-top: 18px; }
            .topbar, .capture-panel { display: block; }
            .summary, .info-grid, .control-layout, .monitor-grid { grid-template-columns: 1fr; }
            .capture-form { justify-content: flex-start; margin-top: 14px; }
            h1 { font-size: 24px; }
        }
    </style>
</head>
<body>
    <main class="page">
        <header class="topbar">
            <div>
                <h1>Smart Waste Kamera 6</h1>
                <p class="subtitle">Dashboard, kontrol otomatis, OpenCV camera external, dan sensor Arduino.</p>
            </div>
            <span id="autoBadge" class="badge muted">Auto Non Aktif</span>
        </header>

        <nav class="nav" aria-label="Menu">
            <button class="nav-button active" type="button" data-page="dashboard">Dashboard</button>
            <button class="nav-button" type="button" data-page="control">Control</button>
            <button class="nav-button" type="button" data-page="camera">Camera</button>
        </nav>

        <section id="dashboard" class="section active">
            <div class="summary">
                <div class="metric">
                    <div class="metric-label">Data tampil</div>
                    <div class="metric-value"><?= count($rows) ?></div>
                </div>
                <div class="metric">
                    <div class="metric-label">Foto ditemukan</div>
                    <div class="metric-value"><?= $photoCount ?></div>
                </div>
                <div class="metric">
                    <div class="metric-label">Update terakhir</div>
                    <div class="metric-value"><?= e($latestTime) ?></div>
                </div>
                <div class="metric">
                    <div class="metric-label">Status terakhir</div>
                    <div class="metric-value"><span id="dashboardStatusBadge" class="badge <?= e($latestStatusClass) ?>"><?= e($latestStatusText) ?></span></div>
                </div>
            </div>

            <div class="info-grid">
                <article class="panel">
                    <h2>Informasi Smart Waste</h2>
                    <p class="copy">Smart Waste memantau kondisi tempat sampah memakai sensor ultrasonic HC-SR04 dan kamera OpenCV.</p>
                </article>
                <article class="panel">
                    <h2>Sensor Arduino</h2>
                    <p class="copy">Sensor membaca jarak isi tempat sampah. Kurang dari 10 cm berarti Penuh, 10 cm atau lebih berarti Tidak Penuh.</p>
                </article>
                <article class="panel">
                    <h2>OpenCV Camera</h2>
                    <p class="copy">Camera dipakai untuk capture foto sampah, terpisah dari pembacaan sensor Arduino.</p>
                </article>
                <article class="panel">
                    <h2>Mode Otomatis</h2>
                    <p class="copy">Control dapat menjalankan Capture Foto 2, Cek Sampah, dan laporan Telegram berulang setiap 5 detik.</p>
                </article>
            </div>
        </section>

        <section id="control" class="section">
            <div class="control-layout">
                <div class="panel">
                    <h2>Control Otomatis</h2>
                    <p class="copy">Aktifkan untuk menjalankan Capture Foto 2 dari webcam external, Cek Sampah, dan laporan Telegram secara terus menerus setiap 5 detik.</p>
                    <div class="controls">
                        <label>
                            <span>Port Arduino</span>
                            <input id="sensorPort" value="COM3" autocomplete="off">
                        </label>
                        <label>
                            <span>Batas penuh (cm)</span>
                            <input id="sensorThreshold" type="number" min="1" step="1" value="10">
                        </label>
                        <button id="activateButton" class="button green" type="button">Aktif</button>
                        <button id="deactivateButton" class="button red" type="button" disabled>Non Aktif</button>
                    </div>
                    <div id="controlStatus" class="status-line">Sistem otomatis belum aktif.</div>
                </div>

                <aside class="panel live-status">
                    <h2>Status Live</h2>
                    <span id="liveTrashBadge" class="badge <?= e($latestStatusClass) ?>"><?= e($latestStatusText) ?></span>
                    <div id="liveDistance" class="distance"><?= e(sensor_text($latestSensorValue)) ?></div>
                    <p id="liveMessage" class="message">Menunggu pengecekan sensor.</p>
                </aside>
            </div>
        </section>

        <section id="camera" class="section">
            <section class="capture-panel" aria-label="OpenCV capture">
                <div>
                    <h2>Camera</h2>
                    <p class="copy">Capture Foto 2 memakai kamera external OpenCV, lalu otomatis mendeteksi ada sampah/tidak, jenis Organik/Anorganik, cek sensor, dan mengirim laporan Telegram setiap 5 detik.</p>
                    <div id="cameraStatus" class="status-line" role="status" aria-live="polite" hidden></div>
                </div>
                <form id="captureForm" class="capture-form">
                    <input id="cameraInput" type="hidden" name="camera" value="1">
                    <button id="captureFoto2Button" class="button green" type="submit" data-camera="1">Aktifkan Capture Foto 2</button>
                    <button id="checkTrashButton" class="button yellow" type="button">Cek Sampah</button>
                </form>
            </section>

            <?php if ($error): ?>
                <div class="alert"><?= e($error) ?></div>
            <?php elseif (count($rows) === 0): ?>
                <div class="empty">Belum ada data di database.</div>
            <?php else: ?>
                <div class="monitor-grid">
                    <section class="table-card">
                        <div class="table-title">
                            <h2>Monitor Ruangan</h2>
                            <span class="badge muted">OpenCV Camera</span>
                        </div>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Visual Kamera</th>
                                        <th>Deteksi Sampah</th>
                                        <th>Jenis</th>
                                        <th>Analisis AI</th>
                                        <th>Waktu</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($rows as $row): ?>
                                        <?php
                                            [$jenisText, $jenisClass] = jenis_info($row["jenis"] ?? "");
                                            [$presenceText, $presenceClass] = sampah_presence_info($row);
                                            $image = find_image($row["visual"] ?? "");
                                        ?>
                                        <tr>
                                            <td class="id"><?= e($row["id"] ?? "") ?></td>
                                            <td>
                                                <?php if ($image["src"]): ?>
                                                    <img class="thumb" src="<?= e($image["src"]) ?>" alt="Foto sampah ID <?= e($row["id"] ?? "") ?>">
                                                <?php else: ?>
                                                    <span class="no-photo"><?= e($image["label"]) ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td><span class="badge <?= e($presenceClass) ?>"><?= e($presenceText) ?></span></td>
                                            <td><span class="badge <?= e($jenisClass) ?>"><?= e($jenisText) ?></span></td>
                                            <td class="analysis-cell">
                                                <?php if (!empty($row["analisis_ai"])): ?>
                                                    <details>
                                                        <summary>Lihat analisis</summary>
                                                        <p><?= nl2br(e($row["analisis_ai"])) ?></p>
                                                    </details>
                                                <?php else: ?>
                                                    <span class="no-photo">Belum ada analisis AI</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= e($row["waktu"] ?? "") ?></td>
                                            <td><button class="delete-button" type="button" data-id="<?= e($row["id"] ?? "") ?>">Delete</button></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section class="table-card">
                        <div class="table-title">
                            <h2>Monitor Tempat Sampah</h2>
                            <span class="badge muted">Sensor Arduino</span>
                        </div>
                        <div class="table-wrap">
                            <table class="sensor-table">
                                <thead>
                                    <tr>
                                        <th>Sensor</th>
                                        <th>Jarak</th>
                                        <th>Status</th>
                                        <th>Batas</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td id="trashSensorPort">COM3</td>
                                        <td id="trashSensorDistance">Membaca...</td>
                                        <td><span id="trashSensorStatus" class="badge muted">Membaca sensor...</span></td>
                                        <td id="trashSensorThreshold">10 cm</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p id="trashSensorMessage" class="message" style="margin-top: 10px;">Mengambil data dari sensor ultrasonic Arduino.</p>
                    </section>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <script>
        const navButtons = document.querySelectorAll(".nav-button");
        const sections = document.querySelectorAll(".section");
        const autoBadge = document.getElementById("autoBadge");
        const activateButton = document.getElementById("activateButton");
        const deactivateButton = document.getElementById("deactivateButton");
        const controlStatus = document.getElementById("controlStatus");
        const sensorPort = document.getElementById("sensorPort");
        const sensorThreshold = document.getElementById("sensorThreshold");
        const liveTrashBadge = document.getElementById("liveTrashBadge");
        const dashboardStatusBadge = document.getElementById("dashboardStatusBadge");
        const liveDistance = document.getElementById("liveDistance");
        const liveMessage = document.getElementById("liveMessage");
        const trashSensorPort = document.getElementById("trashSensorPort");
        const trashSensorDistance = document.getElementById("trashSensorDistance");
        const trashSensorStatus = document.getElementById("trashSensorStatus");
        const trashSensorThreshold = document.getElementById("trashSensorThreshold");
        const trashSensorMessage = document.getElementById("trashSensorMessage");
        const captureForm = document.getElementById("captureForm");
        const cameraInput = document.getElementById("cameraInput");
        const cameraStatus = document.getElementById("cameraStatus");
        const checkTrashButton = document.getElementById("checkTrashButton");
        const deleteButtons = document.querySelectorAll(".delete-button");
        const captureFoto2Button = document.getElementById("captureFoto2Button");

        const autoCameraStorageKey = "smartWasteKamera6AutoCamera";
        const autoCameraNextRunKey = "smartWasteKamera6AutoCameraNextRun";
        const autoCycleIntervalMs = 5000;
        const autoCycleIntervalSeconds = autoCycleIntervalMs / 1000;
        let autoTimer = null;
        let autoBusy = false;
        let cameraMonitorTimer = null;
        let cameraMonitorBusy = false;

        function activatePage(pageName, updateHash = true) {
            navButtons.forEach((item) => item.classList.toggle("active", item.dataset.page === pageName));
            sections.forEach((section) => section.classList.toggle("active", section.id === pageName));
            if (updateHash) {
                window.location.hash = pageName;
            }
        }

        navButtons.forEach((button) => {
            button.addEventListener("click", () => activatePage(button.dataset.page));
        });

        function setLine(element, text, className = "") {
            if (!element) {
                return;
            }

            element.hidden = false;
            element.className = `status-line ${className}`.trim();
            element.textContent = text;
        }

        function setTrashStatus(data) {
            const displayStatus = data.status === "Tidak Penuh" ? "Kosong" : data.status;
            data.status = displayStatus;
            const className = displayStatus === "Penuh" ? "danger" : "ok";
            liveTrashBadge.className = `badge ${className}`;
            liveTrashBadge.textContent = displayStatus;
            dashboardStatusBadge.className = `badge ${className}`;
            dashboardStatusBadge.textContent = displayStatus;
            liveDistance.textContent = `${data.distance} cm`;
            liveMessage.textContent = `${data.port} terbaca. Batas penuh: ${data.threshold} cm.`;
            if (trashSensorStatus) {
                trashSensorPort.textContent = data.port;
                trashSensorDistance.textContent = `${data.distance} cm`;
                trashSensorStatus.className = `badge ${className}`;
                trashSensorStatus.textContent = displayStatus;
                trashSensorThreshold.textContent = `${data.threshold} cm`;
                trashSensorMessage.textContent = `Sensor ultrasonic ${data.port} terbaca.`;
            }
        }

        async function captureCamera(cameraIndex, statusElement = cameraStatus, sendTelegram = false, sensorReport = null) {
            const formData = new FormData();
            formData.append("camera", cameraIndex);

            const response = await fetch("capture_opencv.php", {
                method: "POST",
                headers: { "Accept": "application/json" },
                body: formData
            });

            const data = await response.json();
            if (!response.ok || !data.ok) {
                throw new Error(data.error || "Capture gagal.");
            }

            setLine(statusElement, `Foto tersimpan: ${data.visual}`, "success");
            setLine(statusElement, "Foto tersimpan. Mendeteksi jenis sampah...");

            const classifyData = await classifyCapture(data.id, sendTelegram, sensorReport);
            setLine(
                statusElement,
                `Foto tersimpan: ${data.visual}. ${classifyData.deteksi_sampah}. Jenis sampah: ${classifyData.jenis}${classifyData.telegram_sent ? ". Laporan Telegram diproses." : ""}`,
                "success"
            );

            return { capture: data, classify: classifyData };
        }

        async function classifyCapture(rowId, sendTelegram = false, sensorReport = null) {
            const formData = new FormData();
            if (rowId) {
                formData.append("id", rowId);
            }
            if (sendTelegram) {
                formData.append("telegram", "1");
            }
            if (sensorReport) {
                formData.append("sensor_status", sensorReport.status || "");
                formData.append("sensor_distance", sensorReport.distance ?? "");
                formData.append("sensor_port", sensorReport.port || "");
                formData.append("sensor_threshold", sensorReport.threshold ?? "");
            }

            const response = await fetch("classify_capture.php", {
                method: "POST",
                headers: { "Accept": "application/json" },
                body: formData
            });

            const data = await response.json();
            if (!response.ok || !data.ok) {
                throw new Error(data.error || "Deteksi jenis sampah gagal.");
            }

            return data;
        }

        async function checkTrash(statusElement = cameraStatus) {
            const formData = new FormData();
            formData.append("port", sensorPort.value || "COM3");
            formData.append("threshold", sensorThreshold.value || "10");

            const response = await fetch("sensor_test_api.php", {
                method: "POST",
                headers: { "Accept": "application/json" },
                body: formData
            });

            const data = await response.json();
            if (!response.ok || !data.ok) {
                throw new Error(data.error || "Cek sampah gagal.");
            }

            setTrashStatus(data);
            setLine(statusElement, `Status tempat sampah: ${data.status} (${data.distance} cm)`, "success");
            return data;
        }

        function setCameraMonitorUi(active) {
            captureFoto2Button.textContent = active ? "Stop Monitor" : "Aktifkan Capture Foto 2";
            captureFoto2Button.classList.toggle("yellow", active);
            captureFoto2Button.classList.toggle("green", !active);
            autoBadge.className = active ? "badge ok" : (autoTimer ? "badge ok" : "badge muted");
            autoBadge.textContent = active ? "Monitor Camera Aktif" : (autoTimer ? "Auto Aktif" : "Auto Non Aktif");
        }

        async function runCameraMonitorCycle(refreshAfter = false) {
            if (cameraMonitorBusy) {
                return;
            }

            cameraMonitorBusy = true;
            captureFoto2Button.disabled = true;
            setLine(cameraStatus, "Monitor aktif: capture foto, cek sampah, dan kirim Telegram...");

            try {
                const trashData = await checkTrash(cameraStatus);
                await captureCamera("1", cameraStatus, true, trashData);
                setLine(cameraStatus, `Siklus selesai. Halaman Camera direfresh, siklus berikutnya ${autoCycleIntervalSeconds} detik lagi.`, "success");
                if (refreshAfter) {
                    window.localStorage.setItem(autoCameraNextRunKey, String(Date.now() + autoCycleIntervalMs));
                    window.location.hash = "camera";
                    window.setTimeout(() => window.location.reload(), 900);
                }
            } catch (error) {
                setLine(cameraStatus, error.message, "error");
                if (window.localStorage.getItem(autoCameraStorageKey) === "1") {
                    window.localStorage.setItem(autoCameraNextRunKey, String(Date.now() + autoCycleIntervalMs));
                    cameraMonitorTimer = window.setTimeout(() => {
                        cameraMonitorTimer = null;
                        runCameraMonitorCycle(true);
                    }, autoCycleIntervalMs);
                }
            } finally {
                cameraMonitorBusy = false;
                captureFoto2Button.disabled = false;
            }
        }

        function startCameraMonitor(runNow = true) {
            if (cameraMonitorTimer) {
                return;
            }

            window.localStorage.setItem(autoCameraStorageKey, "1");
            activatePage("camera");
            setCameraMonitorUi(true);
            const nextRunAt = Number(window.localStorage.getItem(autoCameraNextRunKey) || "0");
            const delay = runNow ? Math.max(0, nextRunAt - Date.now()) : autoCycleIntervalMs;
            if (delay > 0) {
                setLine(cameraStatus, `Monitor aktif. Siklus berikutnya ${Math.ceil(delay / 1000)} detik lagi.`, "success");
            }
            cameraMonitorTimer = window.setTimeout(() => {
                cameraMonitorTimer = null;
                runCameraMonitorCycle(true);
            }, delay);
        }

        function stopCameraMonitor() {
            if (cameraMonitorTimer) {
                window.clearTimeout(cameraMonitorTimer);
                cameraMonitorTimer = null;
            }

            window.localStorage.removeItem(autoCameraStorageKey);
            window.localStorage.removeItem(autoCameraNextRunKey);
            setCameraMonitorUi(false);
            setLine(cameraStatus, "Monitor camera dinonaktifkan.");
        }

        async function runAutoCycle() {
            if (autoBusy) {
                return;
            }

            autoBusy = true;
            setLine(controlStatus, "Menjalankan Capture Foto 2 kamera external dan Cek Sampah...");

            try {
                const trashData = await checkTrash(controlStatus);
                await captureCamera("1", controlStatus, true, trashData);
                setLine(controlStatus, `Auto aktif. Siklus berikutnya ${autoCycleIntervalSeconds} detik lagi.`, "success");
            } catch (error) {
                setLine(controlStatus, error.message, "error");
            } finally {
                autoBusy = false;
            }
        }

        activateButton.addEventListener("click", () => {
            if (autoTimer) {
                return;
            }

            autoBadge.className = "badge ok";
            autoBadge.textContent = "Auto Aktif";
            activateButton.disabled = true;
            deactivateButton.disabled = false;
            runAutoCycle();
            autoTimer = window.setInterval(runAutoCycle, autoCycleIntervalMs);
        });

        deactivateButton.addEventListener("click", () => {
            if (autoTimer) {
                window.clearInterval(autoTimer);
                autoTimer = null;
            }

            autoBadge.className = "badge muted";
            autoBadge.textContent = "Auto Non Aktif";
            activateButton.disabled = false;
            deactivateButton.disabled = true;
            setLine(controlStatus, "Sistem otomatis dinonaktifkan.");
        });

        captureForm.addEventListener("submit", async (event) => {
            event.preventDefault();
            cameraInput.value = event.submitter?.dataset.camera || "1";

            if (window.localStorage.getItem(autoCameraStorageKey) === "1") {
                stopCameraMonitor();
            } else {
                startCameraMonitor(true);
            }
        });

        checkTrashButton.addEventListener("click", async () => {
            checkTrashButton.disabled = true;
            checkTrashButton.textContent = "Checking...";
            setLine(cameraStatus, "Membaca sensor Arduino...");

            try {
                await checkTrash();
            } catch (error) {
                setLine(cameraStatus, error.message, "error");
            } finally {
                checkTrashButton.disabled = false;
                checkTrashButton.textContent = "Cek Sampah";
            }
        });

        deleteButtons.forEach((button) => {
            button.addEventListener("click", async () => {
                const rowId = button.dataset.id;
                if (!rowId || !window.confirm(`Hapus data capture ID ${rowId}?`)) {
                    return;
                }

                button.disabled = true;
                button.textContent = "Deleting...";
                setLine(cameraStatus, `Menghapus data capture ID ${rowId}...`);

                try {
                    const formData = new FormData();
                    formData.append("id", rowId);

                    const response = await fetch("delete_capture.php", {
                        method: "POST",
                        headers: { "Accept": "application/json" },
                        body: formData
                    });

                    const data = await response.json();
                    if (!response.ok || !data.ok) {
                        throw new Error(data.error || "Data gagal dihapus.");
                    }

                    setLine(cameraStatus, "Data capture berhasil dihapus.", "success");
                    window.setTimeout(() => window.location.reload(), 700);
                } catch (error) {
                    setLine(cameraStatus, error.message, "error");
                    button.disabled = false;
                    button.textContent = "Delete";
                }
            });
        });

        const initialPage = window.location.hash === "#camera" ? "camera" : "dashboard";
        activatePage(initialPage, false);
        if (window.localStorage.getItem(autoCameraStorageKey) === "1") {
            startCameraMonitor(true);
        } else {
            setCameraMonitorUi(false);
        }

        checkTrash(controlStatus).catch((error) => {
            if (trashSensorStatus) {
                trashSensorStatus.className = "badge muted";
                trashSensorStatus.textContent = "Sensor belum terbaca";
                trashSensorDistance.textContent = "-";
                trashSensorMessage.textContent = error.message;
            }
            liveMessage.textContent = error.message;
        });
    </script>
</body>
</html>
