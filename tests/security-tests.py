"""Kişiye Özel Baskı güvenlik testleri: yerel bir TEST sitesine karşı saldırı senaryoları.

Kullanım: P3DP_BASE=http://localhost:8080 P3DP_ROOT=/path/to/private-root P3DP_TEXT=11 P3DP_LOGO=12 P3DP_KEY=13 P3DP_ORDER=21 python3 security-tests.py
Canlı siteye karşı ÇALIŞTIRMAYIN: sahte yüklemeler ve sepetler oluşturur.
"""
import requests, struct, gzip, io, re, json, os, sys, time
B=os.environ.get('P3DP_BASE','http://localhost:8080')
ROOT=os.environ['P3DP_ROOT'].rstrip('/')
ADMIN_PW=os.environ.get('P3DP_ADMIN_PW','admin')
ORDER=int(os.environ.get('P3DP_ORDER','21'))
AJ=B+'/wp-admin/admin-ajax.php'
LOGO_PID=int(os.environ.get('P3DP_LOGO',12)); KEY_PID=int(os.environ.get('P3DP_KEY',13)); TEXT_PID=int(os.environ.get('P3DP_TEXT',11))
results=[]
def rec(name, ok, detail=''):
    results.append((name, ok, detail)); print(('GECTI ' if ok else 'ACIK  ')+name+(' | '+detail if detail else ''))

def stl_box(w,h,d,tris=12):
    # basit kutu STL (mm)
    v=[(0,0,0),(w,0,0),(w,h,0),(0,h,0),(0,0,d),(w,0,d),(w,h,d),(0,h,d)]
    f=[(0,2,1),(0,3,2),(4,5,6),(4,6,7),(0,1,5),(0,5,4),(1,2,6),(1,6,5),(2,3,7),(2,7,6),(3,0,4),(3,4,7)]
    out=b'\0'*80+struct.pack('<I',len(f))
    for a,b_,c in f: out+=struct.pack('<12fH',0,0,0,*v[a],*v[b_],*v[c],0)
    return out
from PIL import Image
_b=io.BytesIO(); Image.new('RGB',(400,300),(200,30,30)).save(_b,'PNG'); PNG=_b.getvalue()
_b=io.BytesIO(); Image.new('RGB',(400,300),(30,30,200)).save(_b,'JPEG'); JPG=_b.getvalue()

NONCE=requests.post(AJ,data={'action':'p3dp_nonce'}).json()['data']['nonce']
def upload(files, typ='logo', ip=None, nonce=None):
    r=requests.post(AJ,data={'action':'p3dp_upload','type':typ,'nonce':NONCE if nonce is None else nonce},files=files)
    try: return r.status_code, r.json()
    except Exception: return r.status_code, r.text[:200]

# 1 PHP dosyası .png adıyla
c,j=upload({'logo':('x.png',b'<?php echo 1; ?>','image/png'),'stl_0':('a.stl',stl_box(50,50,4),'model/stl')})
rec('PHP dosyasını logo diye yükleme reddedilir', c==400, str(j)[:80])
# 2 Polyglot: gerçek PNG + sonuna php
c,j=upload({'logo':('x.php',PNG+b'<?php system($_GET[1]); ?>','image/png'),'stl_0':('a.stl',stl_box(50,50,4),'model/stl')})
tok = j['data']['token'] if c==200 else None
if tok:
    d=ROOT+'/designs/'+tok
    names=os.listdir(d)
    rec('Yüklenen dosyalar çalıştırılabilir uzantı almaz', all(not n.endswith(('.php','.phtml','.phar')) for n in names), ','.join(names))
# 3 gzip bombası (1 GB sıfır)
bomb=io.BytesIO()
with gzip.GzipFile(fileobj=bomb,mode='wb',compresslevel=9) as g:
    chunk=b'\0'*(1<<20)
    for _ in range(1024): g.write(chunk)
t=time.time(); c,j=upload({'stl_0':('a.stl.gz',bomb.getvalue(),'application/gzip')})
rec('Gzip bombası reddedilir', c==400, f'{c} {round(time.time()-t,1)}s')
# 4 STL olmayan dosya
c,j=upload({'stl_0':('a.stl',b'solid x\nendsolid','model/stl')})
rec('Geçersiz STL reddedilir', c==400)
# 5 geçersiz tip
c,j=upload({'stl_0':('a.stl',stl_box(10,10,1),'model/stl')},typ='../../x')
rec('Geçersiz ürün tipi reddedilir', c==400)

# 6 Fiyat oynama: 5 cm fiyatı öde, 25 cm STL yükle
def add_to_cart(s, pid, fields):
    data={'add-to-cart':str(pid),'quantity':'1'}; data.update(fields)
    r=s.post(B+'/?p=%d'%pid,data=data)
    return r
def cart_total(s):
    r=s.post(B+'/?wc-ajax=get_refreshed_fragments'); 
    st=s.get(B+'/wp-json/wc/store/v1/cart').json()
    return st['totals']['total_price'], [(i['name'],i['prices']['price']) for i in st['items']]
c,j=upload({'logo':('l.jpg',JPG,'image/jpeg'),'stl_0':('renk1.stl',stl_box(250,180,4),'model/stl')})
s=requests.Session()
add_to_cart(s,LOGO_PID,{'p3dp_size':'5','p3dp_colors':'["#ff0000"]','p3dp_upload':j['data']['token'],'p3dp_dims':'50x36'})
tot,items=cart_total(s)
rec('25 cm logo, 5 cm fiyatına sepete eklenemez', not items, f'sepet={items}')

# 7 Başka tipin yüklemesi (logo yok) ile logo siparişi
c,j=upload({'stl_0':('a.stl',stl_box(40,40,4),'model/stl')},typ='text')
s=requests.Session(); add_to_cart(s,LOGO_PID,{'p3dp_size':'5','p3dp_colors':'["#ff0000"]','p3dp_upload':j['data']['token']})
tot,items=cart_total(s); rec('Logosuz yükleme ile logo ürünü eklenemez', not items, str(items))

# 8 Boyut sınırları
for sz in ['0','-5','26','1e9','abc']:
    s=requests.Session(); add_to_cart(s,TEXT_PID,{'p3dp_text':'ALI','p3dp_size':sz})
    tot,items=cart_total(s); rec(f'Geçersiz boyut ({sz}) reddedilir', not items, str(items))

# 9 Alan olmadan ekleme (GET ?add-to-cart, Store API)
s=requests.Session(); s.get(B+'/?add-to-cart=%d'%TEXT_PID); tot,items=cart_total(s)
rec('Tasarımsız ?add-to-cart reddedilir', not items, str(items))
s=requests.Session(); st=s.get(B+'/wp-json/wc/store/v1/cart'); nonce=st.headers.get('Nonce')
r=s.post(B+'/wp-json/wc/store/v1/cart/add-item',json={'id':LOGO_PID,'quantity':1},headers={'Nonce':nonce})
tot,items=cart_total(s); rec('Store API ile tasarımsız ekleme reddedilir', not items, f'{r.status_code} {items}')

# 10 XSS denemeleri
s=requests.Session()
c,j=upload({'stl_0':('a.stl',stl_box(50,20,4.5),'model/stl')},typ='keychain')
add_to_cart(s,KEY_PID,{'p3dp_source':'text','p3dp_text':'<img src=x onerror=alert(1)>Ali','p3dp_size':'5','p3dp_colors':'["#000000","\\"><script>alert(1)</script>"]','p3dp_plate_color':'"><svg onload=alert(1)>','p3dp_upload':j['data']['token'],'p3dp_dims':'50x20'})
cart=s.get(B+'/cart/').text
st=s.get(B+'/wp-json/wc/store/v1/cart').text
rec('XSS: sepet sayfasında çalıştırılabilir etiket yok', 'onerror=alert' not in cart and '<svg onload' not in cart and 'onerror=alert' not in st, '')
# Metin harf ürünü script
s=requests.Session(); add_to_cart(s,TEXT_PID,{'p3dp_text':'<script>alert(1)</script>','p3dp_size':'5'})
tot,items=cart_total(s); rec('Harf ürününde etiketli yazı reddedilir', not items, str(items))

# 11 Yönetici indirme uçları: girişsiz / müşteri / nonce'suz / yol aşımı
r=requests.get(B+'/wp-admin/admin-post.php?action=p3dp_file&item=1&what=design:../../../../wp-config.php',allow_redirects=False)
rec('Girişsiz indirme engellenir', r.status_code in (302,400,403) or 'wp-login' in r.headers.get('location',''), str(r.status_code))
cs=requests.Session(); cs.post(B+'/wp-login.php',data={'log':'musteri','pwd':'musteri123','wp-submit':'Log In','testcookie':'1'},cookies={'wordpress_test_cookie':'WP Cookie check'})
r=cs.get(B+'/wp-admin/admin-post.php?action=p3dp_file&item=1&what=zip',allow_redirects=False)
rec('Müşteri hesabı nonce olmadan indiremez', r.status_code in (403,302) or 'link you followed has expired' in r.text, str(r.status_code))
for a in ['p3dp_save','p3dp_upload','p3dp_product']:
    r=cs.post(B+'/wp-admin/admin-post.php',data={'action':a,'type':'text'},allow_redirects=False)
    rec(f'Müşteri hesabı yönetici işlemi yapamaz ({a})', r.status_code in (403,302) or 'expired' in r.text, str(r.status_code))
# 12 doğrudan dosya erişimi (Apache .htaccess)
ht=ROOT+'/.htaccess'
rec('Yükleme klasöründe erişim engeli (.htaccess) var', os.path.exists(ht) and 'denied' in open(ht).read())

# 13 Toplam boyut sınırı: 3 x 15 MB (gzip ile küçük gönderilir)
big=b'\0'*80+struct.pack('<I',300000)+b'\0'*(50*300000)
gz=gzip.compress(big)
c,j=upload({'stl_0':('a.stl.gz',gz,'application/gzip'),'stl_1':('b.stl.gz',gz,'application/gzip'),'stl_2':('c.stl.gz',gz,'application/gzip')})
rec('Bir yüklemede toplam 40 MB sınırı uygulanır', c==400, str(c))
# 14 Doğru ölçülü logo kabul edilir (yanlış alarm olmasın)
c,j=upload({'logo':('l.jpg',JPG,'image/jpeg'),'stl_0':('renk1.stl',stl_box(50,36,4),'model/stl')})
s=requests.Session(); add_to_cart(s,LOGO_PID,{'p3dp_size':'5','p3dp_colors':'["#ff0000"]','p3dp_upload':j['data']['token']})
tot,items=cart_total(s); rec('Doğru ölçülü logo sepete eklenir (5 cm fiyatı)', len(items)==1, str(items))
# 15 Süresi dolan tasarım sepetten çıkar
import shutil
shutil.rmtree(ROOT+'/designs/'+j['data']['token'])
tot,items=cart_total(s); s.get(B+'/cart/'); tot,items=cart_total(s)
rec('Dosyaları silinen tasarım sepetten çıkarılır', not items, str(items))
# 16 Yönetici: nonce'lu bağlantıda yol aşımı
a=requests.Session(); a.post(B+'/wp-login.php',data={'log':'admin','pwd':ADMIN_PW,'wp-submit':'Log In','testcookie':'1'},cookies={'wordpress_test_cookie':'WP Cookie check'})
html=a.get(B+'/wp-admin/admin.php?page=wc-orders&action=edit&id=%d'%ORDER).text
m=re.search(r'href="([^"]*action=p3dp_file[^"]*what=design%3A[^"]*)"',html) or re.search(r'href="([^"]*action=p3dp_file[^"]*)"',html)
url=m.group(1).replace('&amp;','&').replace('&#038;','&')
import urllib.parse as up
q=dict(up.parse_qsl(up.urlparse(url).query))
for evil in ['design:../../../../wp-config.php','design:../meta.json','design:meta.json','letter:../../../wp-config']:
    q2=dict(q); q2['what']=evil
    r=a.get(B+'/wp-admin/admin-post.php',params=q2)
    rec(f'Yönetici bağlantısında yol aşımı / kayıtsız dosya engellenir ({evil})', 'DB_PASSWORD' not in r.text and '"created"' not in r.text, str(r.status_code))
# 17 Nonce başka sipariş kalemi için kullanılamaz
q2=dict(q); q2['item']=str(int(q['item'])+1)
r=a.get(B+'/wp-admin/admin-post.php',params=q2)
rec('Bir kalemin nonce\'u başka kalem için geçmez', r.status_code==403 or 'expired' in r.text, str(r.status_code))
# 18 Yönetici mesajı adres çubuğundan enjekte edilemez
r=a.get(B+'/wp-admin/admin.php?page=personalized-3d-prints&p3dp_msg=SAHTE_MESAJ_12345')
rec('Ayarlar sayfası adres çubuğundaki metni bildirim olarak göstermez', not re.search(r'class="notice[^"]*"><p>[^<]*SAHTE_MESAJ', r.text), str(r.status_code))
# 19 Dizi parametreleri 500 hatası vermez
r=requests.post(AJ,data={'action':'p3dp_upload','type':'clock','shape':'round','photo_name[]':'x','nonce':NONCE})
rec('Dizi parametresi sunucu hatası vermez', r.status_code<500, str(r.status_code))
# 20 Güvenlik anahtarı olmadan / yanlış anahtarla yükleme
for bad in ['','yanlis']:
    c,j=upload({'stl_0':('a.stl',stl_box(50,20,4),'model/stl')},typ='text',nonce=bad)
    rec(f'Geçersiz nonce ile yükleme reddedilir ({bad or "boş"})', c==403, str(j)[:80])
print('---'); print(sum(1 for r in results if r[1]),'/',len(results),'geçti')
