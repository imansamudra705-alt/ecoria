<!DOCTYPE html>
<html>
<head>
    <title>Smart Waste Dashboard</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<body style="font-family: Arial; background:#0f172a; color:white">

<h2 align="center">🚮 SMART WASTE MONITORING</h2>

<canvas id="chart" width="400" height="150"></canvas>

<div id="data"></div>

<script>
async function loadData() {
    let res = await fetch("api.php");
    let data = await res.json();

    let html = "";
    let labels = [];
    let values = [];

    data.forEach(d => {
        let status = "AMAN";
        let color = "green";

        if (d.kapasitas < 10) {
            status = "PENUH";
            color = "red";
        } else if (d.kapasitas < 30) {
            status = "HAMPIR";
            color = "orange";
        }

        html += `
        <div style="background:#1e293b;padding:10px;margin:10px;border-left:5px solid ${color}">
            ID: ${d.id} <br>
            Kapasitas: ${d.kapasitas} cm <br>
            Status: ${status} <br>
            Waktu: ${d.waktu}
        </div>
        `;

        labels.push(d.id);
        values.push(d.kapasitas);
    });

    document.getElementById("data").innerHTML = html;

    drawChart(labels, values);
}

let chart;

function drawChart(labels, values) {
    if(chart) chart.destroy();

    let ctx = document.getElementById('chart').getContext('2d');

    chart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels.reverse(),
            datasets: [{
                label: 'Kapasitas Sampah (cm)',
                data: values.reverse()
            }]
        }
    });
}

// refresh tiap 3 detik
setInterval(loadData, 3000);

loadData();
</script>

</body>
</html>