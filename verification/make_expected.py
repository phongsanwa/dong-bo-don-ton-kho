"""Chương trình đã tạo tests/expected.json, tính từ dữ liệu gốc, không dùng code Laravel.

python verification/make_expected.py <thư mục dữ liệu> <file kết quả>
Ghi ra file khác rồi so với tests/expected.json; không ghi đè file đó để test đạt.
"""
import json,csv,datetime as dt,collections,sys
if len(sys.argv)!=3: sys.exit(__doc__)
R=sys.argv[1]+'/'
VN=dt.timezone(dt.timedelta(hours=7)); J=lambda c:json.load(open(R+f'don_{c}.json',encoding='utf-8-sig'))
ev=[]
for r in J('shopee'): ev.append(('shopee',r['order_sn'],{'READY_TO_SHIP':'new','CANCELLED':'x','TO_RETURN':'x'}[r['order_status']],dt.datetime.fromtimestamp(r['update_time'],VN),{'WH_HN':'HN','WH_HCM':'HCM'}[r['warehouse_code']],[(i['model_sku'],i['model_quantity_purchased'],i['model_discounted_price']) for i in r['item_list']]))
for r in J('tiktok'):
    d=r['data']; ev.append(('tiktok',d['order_id'],{'AWAITING_SHIPMENT':'new','CANCELLED':'x','RETURN_COMPLETED':'x'}[d['status']],dt.datetime.fromisoformat(d['update_time']).astimezone(VN),'HN' if d['fulfillment']['warehouse']['name']=='Kho Hà Nội' else 'HCM',[(i['seller_sku'],i['quantity'],int(i['sale_price'])) for i in d['line_items']]))
for r in J('web'): ev.append(('web',r['ma_don'],{'moi':'new','huy':'x','hoan':'x'}[r['trang_thai']],dt.datetime.strptime(r['thoi_gian'],'%d/%m/%Y %H:%M').replace(tzinfo=VN),r['kho_xuat'],[(i['ma'],i['sl'],i['don_gia']) for i in r['san_pham']]))
ev.sort(key=lambda e:e[3])
st={};mn={}
for r in csv.DictReader(open(R+'ton_kho_dau_ky.csv',encoding='utf-8-sig')): st[r['ma_sp'],r['kho']]=int(r['ton_dau_ky']); mn[r['ma_sp'],r['kho']]=int(r['ton_toi_thieu'])
O={};cnt=collections.Counter();rej=[];dup=[]
for c,i,t,at,w,it in ev:
    k=(c,i)
    if t=='new':
        if k in O: cnt['duplicate']+=1; dup.append({'channel':c,'order':i}); continue
        need=collections.Counter()
        for s,q,_ in it: need[s]+=q
        short={s:[q,st[s,w]] for s,q in need.items() if q>st[s,w]}
        if short: O[k]=None; cnt['rejected']+=1; rej.append({'channel':c,'order':i,'warehouse':w,'at':at.isoformat(),'short':dict(sorted(short.items()))})
        else:
            for s,q in need.items(): st[s,w]-=q
            O[k]=[need,w,at,sum(q*p for _,q,p in it)]; cnt['accepted']+=1
    elif O.get(k):
        for s,q in O[k][0].items(): st[s,O[k][1]]+=q
        O[k]=None; cnt['restocked']+=1
    else: cnt['ignored']+=1
rev=collections.defaultdict(dict)
for (c,_),o in O.items():
    if o: d=o[2].date().isoformat(); rev[d][c]=rev[d].get(c,0)+o[3]
key=lambda r:(r['channel'],r['order'])
out={'source':'Tính bằng chương trình Python riêng từ file gốc, không phải đáp án của công ty. Không sửa file này để test đạt.',
 'events':{'total':len(ev),**dict(sorted(cnt.items()))},
 'stock':{s:{'HCM':st[s,'HCM'],'HN':st[s,'HN']} for s in sorted({a for a,_ in st})},
 'rejected':sorted(rej,key=key),'duplicates':sorted(dup,key=key),
 'alerts':[{'sku':s,'warehouse':w,'qty':st[s,w],'min_qty':mn[s,w]} for s,w in sorted(st) if st[s,w]<mn[s,w]],
 'revenue':{d:dict(sorted(v.items())) for d,v in sorted(rev.items())}}
json.dump(out,open(sys.argv[2],'w',encoding='utf-8',newline='\n'),ensure_ascii=False,indent=2); open(sys.argv[2],'a',newline='\n').write('\n')
print(out['events'],len(st),len(rej),len(dup),len(out['alerts']),sum(sum(v.values()) for v in rev.values()))
