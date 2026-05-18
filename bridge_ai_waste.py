import mysql.connector
import requests
import json
import telebot
import time
import os

# --- KONFIGURASI ---
DB_CONFIG = {
    "host": "localhost",
    "user": "root",
    "password": "",
    "database": "smart_waste",
    "use_pure": True
}

# Set these values in your local environment or .env file.
TELEGRAM_TOKEN = os.getenv("TELEGRAM_TOKEN", "")
CHAT_ID = os.getenv("TELEGRAM_CHAT_ID", "")
OPENROUTER_KEY = os.getenv("OPENROUTER_KEY", "")

bot = telebot.TeleBot(TELEGRAM_TOKEN) if TELEGRAM_TOKEN else None

def get_ai_analysis(jarak):
    try:
        url_api = "https://openrouter.ai/api/v1/chat/completions"
        prompt = f"Tempat sampah berjarak {jarak} cm. Berikan saran singkat bahasa Indonesia apakah perlu dikosongkan."
        
        payload = {
            "model": "openai/gpt-4o-mini",
            "messages": [{"role": "user", "content": prompt}]
        }
        
        response = requests.post(
            url=url_api,
            headers={
                "Authorization": f"Bearer {OPENROUTER_KEY}",
                "HTTP-Referer": "http://localhost",
                "Content-Type": "application/json"
            },
            data=json.dumps(payload),
            timeout=15
        )
        
        if response.status_code == 200:
            data = response.json()
            return data['choices'][0]['message']['content']
        else:
            return f"Error API ({response.status_code})"
    except Exception as e:
        return f"Gagal kontak AI: {e}"

def monitor_database():
    last_processed_id = 0
    print("[*] Memulai monitor database untuk @CyberGumi_Bot...")
    
    while True:
        conn = None
        try:
            conn = mysql.connector.connect(**DB_CONFIG)
            cursor = conn.cursor(dictionary=True, buffered=True)
            
            if last_processed_id == 0:
                cursor.execute("SELECT MAX(id) as max_id FROM monitoring")
                res = cursor.fetchone()
                last_processed_id = res['max_id'] if res['max_id'] else 0
                print(f"[*] Terhubung! Menunggu data baru... (ID terakhir: {last_processed_id})")

            while True:
                conn.commit()
                cursor.execute("SELECT * FROM monitoring WHERE id > %s ORDER BY id ASC LIMIT 1", (last_processed_id,))
                new_data = cursor.fetchone()

                if new_data:
                    current_id = new_data['id']
                    jarak_input = new_data['kapasitas']
                    waktu = new_data['waktu']
                    
                    print(f"[!] Data baru terdeteksi! ID: {current_id}")
                    analisis = get_ai_analysis(jarak_input)
                    
                    pesan = (f"🔔 *LAPORAN SMART WASTE*\n\n"
                             f"🆔 ID: {current_id}\n"
                             f"📏 Kapasitas: {jarak_input} cm\n"
                             f"⏰ Waktu: {waktu}\n\n"
                             f"🤖 *Analisis AI:* \n{analisis}")
                    
                    if bot and CHAT_ID:
                        bot.send_message(CHAT_ID, pesan, parse_mode='Markdown')
                        print("[OK] Sukses kirim ke Telegram.")
                    else:
                        print("[!] TELEGRAM_TOKEN/TELEGRAM_CHAT_ID belum tersedia; pesan tidak dikirim.")
                    last_processed_id = current_id
                
                time.sleep(3)
        except Exception as e:
            print(f"[!] Error: {e}. Reconnect dalam 5 detik...")
            time.sleep(5)
        finally:
            if conn and conn.is_connected():
                cursor.close()
                conn.close()

if __name__ == "__main__":
    monitor_database()
