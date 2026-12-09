"""Đo thô tốc độ GET /pets/{id} của hai bản Pet Service (FastAPI và Django).

Cách dùng:
  1. Chạy MỘT bản ở cổng 3002.
  2. python benchmark_pet.py [tổng request] [số luồng] [id hồ sơ]
     ví dụ: python benchmark_pet.py 2000 16 2
  3. Tắt bản đó, chạy bản còn lại rồi đo lại, so hai con số.
"""
import http.client
import json
import sys
import threading
import time

import jwt

HOST, PORT = "localhost", 3002
TOTAL = int(sys.argv[1]) if len(sys.argv) > 1 else 2000
THREADS = int(sys.argv[2]) if len(sys.argv) > 2 else 16
PET_ID = int(sys.argv[3]) if len(sys.argv) > 3 else 1   # id hồ sơ có thật trong CSDL của bạn

token = jwt.encode({"user_id": 1, "role": "admin"}, "pawpay_dev_secret_2026", algorithm="HS256")
headers = {"Authorization": f"Bearer {token}"}
lat, errors, lock = [], [0], threading.Lock()


def worker(n):
    conn = http.client.HTTPConnection(HOST, PORT, timeout=10)
    for _ in range(n):
        t = time.perf_counter()
        try:
            conn.request("GET", f"/pets/{PET_ID}", headers=headers)
            r = conn.getresponse()
            r.read()
            ok = r.status == 200
        except Exception:
            ok = False
            conn = http.client.HTTPConnection(HOST, PORT, timeout=10)
        d = time.perf_counter() - t
        with lock:
            lat.append(d)
            if not ok:
                errors[0] += 1


start = time.perf_counter()
ths = [threading.Thread(target=worker, args=(TOTAL // THREADS,)) for _ in range(THREADS)]
[t.start() for t in ths]
[t.join() for t in ths]
total = time.perf_counter() - start
lat.sort()
print(json.dumps({
    "requests": len(lat), "errors": errors[0], "seconds": round(total, 2),
    "req_per_sec": round(len(lat) / total),
    "p50_ms": round(lat[len(lat) // 2] * 1000, 1), "p95_ms": round(lat[int(len(lat) * 0.95)] * 1000, 1),
}, ensure_ascii=False))