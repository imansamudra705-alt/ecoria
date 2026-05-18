<?php
mysqli_report(MYSQLI_REPORT_OFF);

$conn = new mysqli("localhost", "root", "", "smart_waste");
$rows = [];
$error = null;

if ($conn->connect_error) {
    $error = "Koneksi database gagal.";
} else {
    $conn->set_charset("utf8mb4");
    $sql = "SELECT id, visual, jarak, kapasitas, jenis, waktu FROM monitoring ORDER BY waktu DESC LIMIT 10";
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

    return ["Tidak Penuh", "ok"];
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

    return ["Belum discan", "muted"];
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
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Waste - Kamera 3</title>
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

        * {
            box-sizing: border-box;
        }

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
            margin-bottom: 18px;
        }

        h1 {
            margin: 0 0 6px;
            font-size: 28px;
            line-height: 1.2;
        }

        .subtitle {
            margin: 0;
            color: var(--muted);
        }

        .refresh {
            color: var(--muted);
            font-size: 14px;
            white-space: nowrap;
        }

        .summary {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 18px;
        }

        .metric {
            background: var(--panel);
            border: 1px solid var(--line);
            border-radius: 8px;
            padding: 14px 16px;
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

        .capture-title {
            margin: 0 0 4px;
            font-size: 18px;
            line-height: 1.25;
        }

        .capture-copy {
            margin: 0;
            color: var(--muted);
            font-size: 14px;
        }

        .capture-form {
            display: flex;
            align-items: flex-end;
            gap: 10px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .field {
            display: grid;
            gap: 6px;
            color: var(--muted);
            font-size: 13px;
        }

        .field input {
            width: 132px;
            height: 40px;
            border: 1px solid var(--line);
            border-radius: 8px;
            padding: 0 10px;
            color: var(--text);
            font: inherit;
            background: #fff;
        }

        .capture-button {
            height: 40px;
            border: 0;
            border-radius: 8px;
            padding: 0 16px;
            color: #fff;
            background: var(--blue);
            font: inherit;
            font-weight: 700;
            cursor: pointer;
        }

        .capture-button.secondary {
            background: var(--green);
        }

        .capture-button.check {
            background: var(--yellow);
        }

        .capture-button:hover {
            background: var(--blue-dark);
        }

        .capture-button.secondary:hover {
            background: var(--green-dark);
        }

        .capture-button.check:hover {
            background: #845300;
        }

        .capture-button:disabled {
            cursor: wait;
            opacity: 0.72;
        }

        .capture-status {
            min-height: 20px;
            margin-top: 10px;
            color: var(--muted);
            font-size: 14px;
        }

        .capture-status.success {
            color: var(--green-dark);
            font-weight: 700;
        }

        .capture-status.error {
            color: var(--red);
            font-weight: 700;
        }

        .delete-button {
            min-height: 36px;
            border: 1px solid #ffd1cc;
            border-radius: 8px;
            padding: 0 12px;
            color: var(--red);
            background: #fff5f4;
            font: inherit;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
        }

        .delete-button:hover {
            background: #ffe1de;
        }

        .delete-button:disabled {
            cursor: wait;
            opacity: 0.72;
        }

        .table-wrap {
            overflow-x: auto;
            background: var(--panel);
            border: 1px solid var(--line);
            border-radius: 8px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 920px;
        }

        th,
        td {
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

        tr:last-child td {
            border-bottom: 0;
        }

        .id {
            width: 72px;
            font-weight: 700;
        }

        .sensor {
            font-variant-numeric: tabular-nums;
            font-weight: 700;
        }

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

        .badge {
            display: inline-flex;
            align-items: center;
            min-height: 28px;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 700;
        }

        .badge.ok {
            color: var(--green-dark);
            background: #dff3e8;
        }

        .badge.warning {
            color: var(--yellow);
            background: #fff2cf;
        }

        .badge.danger {
            color: var(--red);
            background: #ffe1de;
        }

        .badge.muted {
            color: var(--muted);
            background: #eef1ef;
        }

        .badge.organic {
            color: var(--green-dark);
            background: #dff3e8;
        }

        .badge.anorganic {
            color: var(--yellow);
            background: #fff2cf;
        }

        .alert,
        .empty {
            background: var(--panel);
            border: 1px solid var(--line);
            border-radius: 8px;
            padding: 18px;
            color: var(--muted);
        }

        @media (max-width: 720px) {
            .page {
                width: min(100% - 20px, 1180px);
                padding-top: 18px;
            }

            .topbar {
                display: block;
            }

            .refresh {
                margin-top: 8px;
                white-space: normal;
            }

            .summary {
                grid-template-columns: 1fr;
            }

            .capture-panel {
                align-items: stretch;
                display: block;
            }

            .capture-form {
                justify-content: flex-start;
                margin-top: 14px;
            }

            h1 {
                font-size: 24px;
            }
        }
    </style>
</head>
<body>
    <main class="page">
        <header class="topbar">
            <div>
                <h1>Visual Monitoring Kamera 3</h1>
                <p class="subtitle">OpenCV camera dan sensor Arduino dipisah.</p>
            </div>
            <div class="refresh">Refresh otomatis tiap 15 detik</div>
        </header>

        <section class="summary" aria-label="Ringkasan monitoring">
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
                <div class="metric-label">Status tempat sampah</div>
                <div class="metric-value">
                    <span id="trashStatusBadge" class="badge <?= e(status_info($latestSensorValue)[1]) ?>"><?= e(status_info($latestSensorValue)[0]) ?></span>
                </div>
            </div>
        </section>

        <section class="capture-panel" aria-label="OpenCV capture">
            <div>
                <h2 class="capture-title">OpenCV Camera & Sensor Arduino</h2>
                <p class="capture-copy">Capture foto memakai OpenCV. Status tempat sampah dicek terpisah dari sensor Arduino.</p>
                <div id="captureStatus" class="capture-status" role="status" aria-live="polite"></div>
            </div>
            <form id="captureForm" class="capture-form">
                <input id="cameraInput" type="hidden" name="camera" value="0">
                <button class="capture-button" type="submit" data-camera="0">Capture Foto</button>
                <button class="capture-button secondary" type="submit" data-camera="1">Capture Foto 2</button>
                <button id="checkTrashButton" class="capture-button check" type="button">Cek Sampah</button>
            </form>
        </section>

        <?php if ($error): ?>
            <div class="alert"><?= e($error) ?></div>
        <?php elseif (count($rows) === 0): ?>
            <div class="empty">Belum ada data di database.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Visual Kamera</th>
                            <th>Jenis</th>
                            <th>Status Tempat Sampah</th>
                            <th>Waktu</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <?php
                                $value = sensor_value($row);
                                [$statusText, $statusClass] = status_info($value);
                                [$jenisText, $jenisClass] = jenis_info($row["jenis"] ?? "");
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
                                <td><span class="badge <?= e($jenisClass) ?>"><?= e($jenisText) ?></span></td>
                                <td><span class="badge <?= e($statusClass) ?>"><?= e($statusText) ?></span></td>
                                <td><?= e($row["waktu"] ?? "") ?></td>
                                <td>
                                    <button
                                        class="delete-button"
                                        type="button"
                                        data-id="<?= e($row["id"] ?? "") ?>"
                                    >Delete</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </main>
    <script>
        const captureForm = document.getElementById("captureForm");
        const cameraInput = document.getElementById("cameraInput");
        const captureButtons = captureForm.querySelectorAll(".capture-button");
        const checkTrashButton = document.getElementById("checkTrashButton");
        const trashStatusBadge = document.getElementById("trashStatusBadge");
        const captureStatus = document.getElementById("captureStatus");
        const deleteButtons = document.querySelectorAll(".delete-button");
        let captureBusy = false;

        setInterval(() => {
            if (!captureBusy) {
                window.location.reload();
            }
        }, 15000);

        captureForm.addEventListener("submit", async (event) => {
            event.preventDefault();
            const activeButton = event.submitter;
            const cameraIndex = activeButton?.dataset.camera || "0";
            const buttonText = activeButton?.textContent || "Capture Foto";

            captureBusy = true;
            cameraInput.value = cameraIndex;
            captureButtons.forEach((button) => {
                button.disabled = true;
            });
            if (activeButton) {
                activeButton.textContent = "Capturing...";
            }
            captureStatus.className = "capture-status";
            captureStatus.textContent = cameraIndex === "1"
                ? "Mengambil foto dari webcam external..."
                : "Mengambil foto dari OpenCV...";

            try {
                const response = await fetch("capture_opencv.php", {
                    method: "POST",
                    headers: { "Accept": "application/json" },
                    body: new FormData(captureForm)
                });

                const data = await response.json();
                if (!response.ok || !data.ok) {
                    throw new Error(data.error || "Capture gagal.");
                }

                captureStatus.className = "capture-status success";
                captureStatus.textContent = `Foto tersimpan: ${data.visual}`;
                window.setTimeout(() => window.location.reload(), 900);
            } catch (error) {
                captureStatus.className = "capture-status error";
                captureStatus.textContent = error.message;
                captureBusy = false;
                captureButtons.forEach((button) => {
                    button.disabled = false;
                });
                if (activeButton) {
                    activeButton.textContent = buttonText;
                }
            }
        });

        checkTrashButton.addEventListener("click", async () => {
            captureBusy = true;
            checkTrashButton.disabled = true;
            checkTrashButton.textContent = "Checking...";
            captureStatus.className = "capture-status";
            captureStatus.textContent = "Membaca status tempat sampah dari sensor Arduino...";

            try {
                const response = await fetch("check_sampah.php", {
                    method: "POST",
                    headers: { "Accept": "application/json" }
                });

                const data = await response.json();
                if (!response.ok || !data.ok) {
                    throw new Error(data.error || "Status sampah belum bisa dicek.");
                }

                trashStatusBadge.className = `badge ${data.className}`;
                trashStatusBadge.textContent = data.status;
                captureStatus.className = "capture-status success";
                captureStatus.textContent = data.waktu
                    ? `Status tempat sampah: ${data.status} (${data.sensor} cm, ${data.waktu})`
                    : `Status tempat sampah: ${data.status}`;
            } catch (error) {
                captureStatus.className = "capture-status error";
                captureStatus.textContent = error.message;
            } finally {
                captureBusy = false;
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
                captureBusy = true;
                captureStatus.className = "capture-status";
                captureStatus.textContent = `Menghapus data capture ID ${rowId}...`;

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

                    captureStatus.className = "capture-status success";
                    captureStatus.textContent = "Data capture berhasil dihapus.";
                    window.setTimeout(() => window.location.reload(), 700);
                } catch (error) {
                    captureStatus.className = "capture-status error";
                    captureStatus.textContent = error.message;
                    captureBusy = false;
                    button.disabled = false;
                    button.textContent = "Delete";
                }
            });
        });
    </script>
</body>
</html>
