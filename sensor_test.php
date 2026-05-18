<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Sensor Sampah</title>
    <style>
        :root {
            --bg: #f4f7f5;
            --panel: #ffffff;
            --text: #17201a;
            --muted: #66736b;
            --line: #dfe7e2;
            --green: #176846;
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
            width: min(760px, calc(100% - 28px));
            margin: 0 auto;
            padding: 32px 0;
        }

        h1 {
            margin: 0 0 6px;
            font-size: 28px;
            line-height: 1.2;
        }

        .subtitle {
            margin: 0 0 18px;
            color: var(--muted);
        }

        .panel {
            background: var(--panel);
            border: 1px solid var(--line);
            border-radius: 8px;
            padding: 18px;
        }

        .controls {
            display: flex;
            align-items: flex-end;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 18px;
        }

        label {
            display: grid;
            gap: 6px;
            color: var(--muted);
            font-size: 13px;
        }

        input {
            width: 140px;
            height: 40px;
            border: 1px solid var(--line);
            border-radius: 8px;
            padding: 0 10px;
            color: var(--text);
            background: #fff;
            font: inherit;
        }

        button {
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

        button:hover {
            background: var(--blue-dark);
        }

        button:disabled {
            cursor: wait;
            opacity: 0.72;
        }

        .result {
            display: grid;
            gap: 10px;
            border-top: 1px solid var(--line);
            padding-top: 18px;
        }

        .status {
            display: inline-flex;
            width: fit-content;
            min-height: 34px;
            align-items: center;
            border-radius: 999px;
            padding: 5px 14px;
            font-size: 18px;
            font-weight: 800;
            background: #eef1ef;
            color: var(--muted);
        }

        .status.full {
            background: #ffe1de;
            color: var(--red);
        }

        .status.ready {
            background: #dff3e8;
            color: var(--green);
        }

        .distance {
            font-size: 42px;
            line-height: 1;
            font-weight: 800;
        }

        .meta,
        .message {
            color: var(--muted);
            line-height: 1.5;
        }

        .message.error {
            color: var(--red);
            font-weight: 700;
        }

        .samples {
            display: grid;
            gap: 6px;
            margin: 0;
            padding: 0;
            list-style: none;
            color: var(--muted);
            font-size: 14px;
        }

        @media (max-width: 560px) {
            .controls {
                display: grid;
            }

            input,
            button {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <main class="page">
        <h1>Test Sensor Sampah</h1>
        <p class="subtitle">HC-SR04 Arduino Uno: kurang dari 10 cm = Penuh, 10 cm atau lebih = Tidak Penuh.</p>

        <section class="panel">
            <form id="sensorForm" class="controls">
                <label>
                    <span>Port Arduino</span>
                    <input name="port" value="COM3" autocomplete="off">
                </label>
                <label>
                    <span>Batas penuh (cm)</span>
                    <input name="threshold" type="number" min="1" step="1" value="10">
                </label>
                <button id="testButton" type="submit">Test Sensor</button>
            </form>

            <div class="result" aria-live="polite">
                <span id="statusBadge" class="status">Belum dites</span>
                <div id="distanceText" class="distance">- cm</div>
                <div id="messageText" class="message">Klik Test Sensor untuk membaca jarak dari Arduino.</div>
                <ul id="samplesList" class="samples"></ul>
            </div>
        </section>
    </main>

    <script>
        const sensorForm = document.getElementById("sensorForm");
        const testButton = document.getElementById("testButton");
        const statusBadge = document.getElementById("statusBadge");
        const distanceText = document.getElementById("distanceText");
        const messageText = document.getElementById("messageText");
        const samplesList = document.getElementById("samplesList");

        function setStatus(status) {
            statusBadge.textContent = status;
            statusBadge.className = "status";

            if (status === "Penuh") {
                statusBadge.classList.add("full");
            } else if (status === "Tidak Penuh") {
                statusBadge.classList.add("ready");
            }
        }

        sensorForm.addEventListener("submit", async (event) => {
            event.preventDefault();
            testButton.disabled = true;
            testButton.textContent = "Testing...";
            setStatus("Membaca...");
            distanceText.textContent = "- cm";
            messageText.className = "message";
            messageText.textContent = "Membaca data serial dari Arduino...";
            samplesList.innerHTML = "";

            try {
                const response = await fetch("sensor_test_api.php", {
                    method: "POST",
                    headers: { "Accept": "application/json" },
                    body: new FormData(sensorForm)
                });

                const data = await response.json();
                if (!response.ok || !data.ok) {
                    throw new Error(data.error || "Sensor belum bisa dites.");
                }

                setStatus(data.status);
                distanceText.textContent = `${data.distance} cm`;
                messageText.textContent = `${data.port} terbaca. Batas penuh: ${data.threshold} cm.`;
                samplesList.innerHTML = data.readings
                    .map((item, index) => `<li>Sample ${index + 1}: ${item.distance} cm</li>`)
                    .join("");
            } catch (error) {
                setStatus("Gagal");
                messageText.className = "message error";
                messageText.textContent = error.message;
            } finally {
                testButton.disabled = false;
                testButton.textContent = "Test Sensor";
            }
        });
    </script>
</body>
</html>
