import argparse
import json
import time

import serial
from serial import SerialException


def json_exit(payload, code=0):
    print(json.dumps(payload, ensure_ascii=False))
    raise SystemExit(code)


def parse_distance(raw):
    text = raw.decode("utf-8", errors="ignore").strip()
    number = "".join(ch for ch in text if ch.isdigit() or ch in ".-")

    if not number:
        raise ValueError(f"Data serial bukan angka: {text}")

    return float(number), text


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--port", default="COM3")
    parser.add_argument("--baud", type=int, default=9600)
    parser.add_argument("--threshold", type=float, default=10)
    parser.add_argument("--samples", type=int, default=5)
    parser.add_argument("--timeout", type=float, default=2)
    args = parser.parse_args()

    readings = []

    try:
        with serial.Serial(args.port, args.baud, timeout=args.timeout) as ser:
            time.sleep(2)
            ser.reset_input_buffer()
            deadline = time.time() + max(4, args.samples * args.timeout)

            while time.time() < deadline and len(readings) < args.samples:
                raw = ser.readline()
                if not raw:
                    continue

                try:
                    distance, source = parse_distance(raw)
                except ValueError:
                    continue

                readings.append({"distance": distance, "raw": source})

        if not readings:
            json_exit(
                {
                    "ok": False,
                    "error": "Tidak ada data jarak yang terbaca dari Arduino.",
                    "port": args.port,
                },
                1,
            )

        latest = readings[-1]["distance"]
        status = "Penuh" if latest < args.threshold else "Kosong"

        json_exit(
            {
                "ok": True,
                "port": args.port,
                "baud": args.baud,
                "threshold": args.threshold,
                "distance": latest,
                "status": status,
                "readings": readings,
            }
        )
    except (PermissionError, SerialException) as exc:
        message = str(exc)
        if "Access is denied" in message or "PermissionError" in message:
            message = (
                f"Port {args.port} sedang dipakai aplikasi/proses lain. "
                "Tutup Arduino Serial Monitor/Serial Plotter atau tunggu proses sensor sebelumnya selesai."
            )

        json_exit(
            {
                "ok": False,
                "error": message,
                "port": args.port,
            },
            1,
        )
    except Exception as exc:
        json_exit(
            {
                "ok": False,
                "error": str(exc),
                "port": args.port,
            },
            1,
        )


if __name__ == "__main__":
    main()
