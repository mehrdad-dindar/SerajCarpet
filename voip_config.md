#!/usr/bin/env python
# -*- coding: utf-8 -*-
"""
Seraj Carpet VoIP Bridge - Robust Agent (v2.0)
Calculates duration accurately, fixes SSL issues, and traces recordings.
"""

import os
import sys
import time
import socket
import glob
import subprocess
import json
import logging

# ================== تنظیمات ==================
LARAVEL_API_URL = "https://serajcarpet.com/api/voip"   # آدرس دامنه شما
VOIP_API_KEY    = "YX7KF4A4mSINi/Jb9zOUqHX3+PW3sHYS4NcNf8BaPpLgrpo4KcCHzYBdjIbk3nq3"

AMI_HOST        = "127.0.0.1"
AMI_PORT        = 5038
AMI_USER        = "crmuser"
AMI_SECRET      = "Master2024"

MONITOR_DIR     = "/var/spool/asterisk/monitor"
LOG_FILE        = "/var/log/seraj-voip.log"
# =============================================

logging.basicConfig(
level=logging.INFO,
format='%(asctime)s [%(levelname)s] %(message)s',
handlers=[
logging.FileHandler(LOG_FILE),
logging.StreamHandler(sys.stdout)
]
)

# دیکشنری نگهداری زمان شروع و فایل هر تماس بر اساس Uniqueid
call_start_times  = {}
active_recordings = {}

def execute_curl(cmd_args):
try:
process = subprocess.Popen(
cmd_args,
stdout=subprocess.PIPE,
stderr=subprocess.PIPE
)
stdout, stderr = process.communicate()
return process.returncode, stdout.strip(), stderr.strip()
except Exception as e:
return -1, "", str(e)

def notify_incoming_call(caller_id, extension, uniqueid, did):
url = LARAVEL_API_URL + "/incoming-call"
payload = json.dumps({
"caller_id": str(caller_id),
"extension": str(extension),
"uniqueid": str(uniqueid),
"did": str(did)
})

    cmd = [
        "curl", "-s", "-k", "-X", "POST", url,
        "-H", "X-API-KEY: " + VOIP_API_KEY,
        "-H", "Content-Type: application/json",
        "-H", "Accept: application/json",
        "-d", payload,
        "--max-time", "6"
    ]
    logging.info("--> Notifying Laravel of incoming call: %s (Uniqueid: %s)" % (caller_id, uniqueid))
    code, res, err = execute_curl(cmd)
    if code == 0 and res:
        logging.info("<-- Laravel response: %s" % res)
    else:
        logging.error("<!- Failed to notify incoming call! Code: %d, Err: %s, Res: %s" % (code, err, res))

def notify_hangup(uniqueid, duration):
url = LARAVEL_API_URL + "/hangup"
payload = json.dumps({
"uniqueid": str(uniqueid),
"duration": int(duration)
})

    cmd = [
        "curl", "-s", "-k", "-X", "POST", url,
        "-H", "X-API-KEY: " + VOIP_API_KEY,
        "-H", "Content-Type: application/json",
        "-H", "Accept: application/json",
        "-d", payload,
        "--max-time", "6"
    ]
    logging.info("--> Notifying Laravel of hangup: %s (Duration: %s s)" % (uniqueid, duration))
    code, res, err = execute_curl(cmd)
    if code == 0 and res:
        logging.info("<-- Laravel hangup response: %s" % res)
    else:
        logging.error("<!- Failed to notify hangup! Err: %s" % err)

def upload_recording(uniqueid, file_path):
if not file_path or not os.path.isfile(file_path):
logging.warning("No audio file found on disk for uniqueid: %s" % uniqueid)
return

    url = LARAVEL_API_URL + "/upload-recording"
    
    cmd = [
        "curl", "-s", "-k", "-X", "POST", url,
        "-H", "X-API-KEY: " + VOIP_API_KEY,
        "-H", "Accept: application/json",
        "-F", "uniqueid=" + str(uniqueid),
        "-F", "recording_file=@" + file_path,
        "--max-time", "45"
    ]
    
    logging.info("--> Uploading audio file [%s] to Laravel..." % file_path)
    code, res, err = execute_curl(cmd)
    if code == 0 and res:
        logging.info("<-- Upload response: %s" % res)
    else:
        logging.error("<!- Upload failed! Code: %d, Err: %s, Res: %s" % (code, err, res))

def find_file_by_uniqueid(uniqueid):
"""جستجوی فایل ضبط شده در دایرکتوری مانیتور بر اساس شماره یکتا"""
patterns = [
MONITOR_DIR + "/*" + str(uniqueid) + "*.*",
MONITOR_DIR + "/*/*/*" + str(uniqueid) + "*.*",
MONITOR_DIR + "/*/*/*/*" + str(uniqueid) + "*.*"
]
for pattern in patterns:
files = glob.glob(pattern)
for f in files:
if f.lower().endswith(('.wav', '.wav49', '.mp3', '.gsm')):
return f
return None

def parse_ami_block(block):
lines = block.split("\r\n")
headers = {}
for line in lines:
if ": " in line:
k, v = line.split(": ", 1)
headers[k.strip()] = v.strip()
return headers

def handle_event(headers):
event_name = headers.get("Event", "")

    # ۱. ثبت نام فایل میکس‌مانیتور
    if event_name == "VarSet" and headers.get("Variable") == "MIXMONITOR_FILENAME":
        uid = headers.get("Uniqueid")
        val = headers.get("Value")
        if uid and val:
            active_recordings[uid] = val
            logging.info("MixMonitor file registered for %s: %s" % (uid, val))

    # ۲. تماس ورودی جدید
    elif event_name == "Newchannel":
        caller_id = headers.get("CallerIDNum", "")
        uniqueid  = headers.get("Uniqueid", "")
        exten     = headers.get("Exten", "101")
        context   = headers.get("Context", "")

        if caller_id and not caller_id.startswith("*") and len(caller_id) >= 4:
            if "from-internal" not in context:
                # ثبت زمان شروع تماس برای محاسبه دقیق مدت
                call_start_times[uniqueid] = time.time()
                did = headers.get("ConnectedLineNum", "")
                notify_incoming_call(caller_id, exten, uniqueid, did)

    # ۳. قطع تماس
    elif event_name == "Hangup":
        uniqueid = headers.get("Uniqueid", "")
        if not uniqueid or uniqueid not in call_start_times:
            return

        # محاسبه دقیق مدت مکالمه
        start_time = call_start_times.pop(uniqueid, time.time())
        duration = int(time.time() - start_time)

        notify_hangup(uniqueid, duration)

        # تاخیر کوتاه ۲ ثانیه‌ای برای نهایی‌شدن انکود فایل ضبط توسط استریسک
        time.sleep(2.0)

        rec_file = active_recordings.pop(uniqueid, None)
        if not rec_file or not os.path.isfile(rec_file):
            rec_file = find_file_by_uniqueid(uniqueid)

        if rec_file:
            logging.info("Found recording file on disk: %s" % rec_file)
            upload_recording(uniqueid, rec_file)
        else:
            logging.info("No recording file generated for call: %s" % uniqueid)

def run_agent():
while True:
try:
logging.info("Connecting to Asterisk AMI (%s:%s)..." % (AMI_HOST, AMI_PORT))
s = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
s.settimeout(15.0)
s.connect((AMI_HOST, AMI_PORT))

            login_cmd = "Action: Login\r\nUsername: %s\r\nSecret: %s\r\nEvents: on\r\n\r\n" % (AMI_USER, AMI_SECRET)
            s.sendall(login_cmd.encode('utf-8'))

            buffer = ""
            s.settimeout(None)
            logging.info("Successfully connected to AMI. Monitoring events...")

            while True:
                data = s.recv(4096)
                if not data:
                    break
                buffer += data.decode('utf-8', errors='ignore')

                while "\r\n\r\n" in buffer:
                    block, buffer = buffer.split("\r\n\r\n", 1)
                    headers = parse_ami_block(block)
                    if "Event" in headers:
                        handle_event(headers)

        except Exception as e:
            logging.error("AMI connection lost: %s. Reconnecting in 5s..." % str(e))
            time.sleep(5)

if __name__ == "__main__":
run_agent()
