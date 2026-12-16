"""Tính lại kết quả từ dữ liệu gốc, không dùng code Laravel. In ra màn hình, không ghi file.

python verification/calc.py [thư mục dữ liệu] [--retry] [--ton TÊN] [--shopee TÊN] [--tiktok TÊN] [--web TÊN]
"""
import argparse, json, csv, sys
from pathlib import Path
from datetime import datetime, timezone, timedelta
p = argparse.ArgumentParser()
p.add_argument("dir", nargs="?", default=Path(__file__).parent.parent / "database" / "data", type=Path)
p.add_argument("--retry", action="store_true", help="đơn bị từ chối mà gửi lại thì thử trừ tồn lần nữa")
p.add_argument("--ton", default="ton_kho_dau_ky.csv")
p.add_argument("--shopee", default="don_shopee.json")
p.add_argument("--tiktok", default="don_tiktok.json")
p.add_argument("--web", default="don_web.json")
sys.stdout.reconfigure(encoding="utf-8")
a = p.parse_args(); RETRY = a.retry
tz = timezone(timedelta(hours=7))
f = lambda n: open(a.dir / n, encoding="utf-8-sig")
stock, minv = {}, {}
for r in csv.DictReader(f(a.ton)):
    stock[(r["ma_sp"], r["kho"])] = int(r["ton_dau_ky"]); minv[(r["ma_sp"], r["kho"])] = int(r["ton_toi_thieu"])
ev = []
for i,o in enumerate(json.load(f(a.shopee))):
    ev.append(dict(ch="shopee", id=o["order_sn"], st={"READY_TO_SHIP":"new","CANCELLED":"cancel","TO_RETURN":"return"}[o["order_status"]],
      t=datetime.fromtimestamp(o["update_time"], tz), kho=o["warehouse_code"].replace("WH_",""),
      items=[(x["model_sku"], x["model_quantity_purchased"]) for x in o["item_list"]], seq=i))
for i,o in enumerate(json.load(f(a.tiktok))):
    d=o["data"]; ev.append(dict(ch="tiktok", id=d["order_id"], st={"AWAITING_SHIPMENT":"new","CANCELLED":"cancel","RETURN_COMPLETED":"return"}[d["status"]],
      t=datetime.fromisoformat(d["update_time"]), kho={"Kho Hà Nội":"HN","Kho Hồ Chí Minh":"HCM"}[d["fulfillment"]["warehouse"]["name"]],
      items=[(x["seller_sku"], x["quantity"]) for x in d["line_items"]], seq=i))
for i,o in enumerate(json.load(f(a.web))):
    ev.append(dict(ch="web", id=o["ma_don"], st={"moi":"new","huy":"cancel","hoan":"return"}[o["trang_thai"]],
      t=datetime.strptime(o["thoi_gian"], "%d/%m/%Y %H:%M").replace(tzinfo=tz), kho=o["kho_xuat"],
      items=[(x["ma"], x["sl"]) for x in o["san_pham"]], seq=i))
ev.sort(key=lambda e:(e["t"], e["ch"], e["seq"]))
state = {}; rejected = []; alerts = set(); dup = 0
for e in ev:
    k=(e["ch"], e["id"]); s=state.get(k)
    if e["st"]=="new":
        if s in ("deducted","restored") or (s=="rejected" and not RETRY): dup+=1; continue
        need={}
        for sku,q in e["items"]: need[(sku,e["kho"])]=need.get((sku,e["kho"]),0)+q
        short=[(sk,stock[sk],q) for sk,q in need.items() if stock[sk]<q]
        if short: state[k]="rejected"; rejected.append((e["t"].strftime("%d/%m %H:%M"),*k,short)); continue
        for sk,q in need.items():
            stock[sk]-=q
            if stock[sk]<minv[sk]: alerts.add(sk)
        state[k]="deducted"; state[k+("items",)]=need
    else:
        if s=="deducted":
            for sk,q in state[k+("items",)].items(): stock[sk]+=q
            state[k]="restored"
print("events", len(ev), "dup-skipped", dup)
print("REJECTED", len(set((r[1],r[2]) for r in rejected)))
for r in rejected: print("  ", r)
print("ALERT (mã từng xuống dưới min):", sorted(alerts))
print("Dưới min cuối kỳ:", sorted(k for k in stock if stock[k]<minv[k]))
for sku in sorted({k[0] for k in stock}): print(sku, "HN", stock[(sku,"HN")], "HCM", stock[(sku,"HCM")])
