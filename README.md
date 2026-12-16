# Đồng bộ đơn hàng và tồn kho đa kênh

Nạp đơn từ Shopee, TikTok Shop và website, trừ/cộng tồn ở 2 kho Hà Nội và
Hồ Chí Minh, xem kết quả trên web. Dùng Laravel 12, Blade, PostgreSQL.

**Chạy thử:** https://dong-bo-don-ton-kho.onrender.com (tài khoản demo gửi trong email).
Máy chủ miễn phí ngủ khi không có người dùng, lần mở đầu có thể chờ khoảng một phút.

## Cách chạy

**Cần có:** PHP 8.2 trở lên đã bật `pdo_pgsql`, Composer, và Docker hoặc một dự án Supabase.
Với XAMPP: bỏ dấu `;` trước `extension=pdo_pgsql` trong `php.ini`.

1. Cài thư viện và tạo cấu hình:

   ```
   composer install
   cp .env.example .env
   php artisan key:generate
   ```

2. Chuẩn bị database, chọn một trong hai:
   - **Trên máy (nên dùng):** `docker compose up -d`. `.env.example` đã điền sẵn kết nối này,
     nạp 250 lượt gửi mất khoảng 2 giây.
   - Supabase: điền kết nối **session pooler, cổng 5432** vào `.env` theo mẫu có sẵn trong file.
     **Nạp thẳng từ Việt Nam lên Supabase ở châu Âu rất chậm, khoảng 40 phút**, vì mỗi lượt gửi cần
     khoảng 31 lượt đi về qua mạng.

3. Tạo bảng, nạp dữ liệu và mở web:

   ```
   php artisan migrate --seed
   php artisan orders:import
   php artisan serve
   ```

4. Mở http://localhost:8000, đăng nhập bằng `DEMO_EMAIL` và `DEMO_PASSWORD` trong `.env`.

| Việc khác | Lệnh |
|---|---|
| Nạp file đơn ở thư mục khác | `php artisan orders:import {thư mục}` |
| Chỉ rõ từng file (đủ 3 file, thứ tự tuỳ ý) | `php artisan orders:import --file=a/don_web.json --file=b/don_shopee.json --file=c/don_tiktok.json` |
| Xoá hết và làm lại từ đầu | `php artisan migrate:fresh --seed` |
| Chạy test (cần database trên máy, không đụng tới `.env`) | `php artisan test` |

## Luồng chạy

```mermaid
flowchart TD
    A[san_pham.csv, ton_kho_dau_ky.csv] -->|migrate --seed| DB[(PostgreSQL)]
    B[3 file đơn JSON] -->|orders:import| C[Adapter từng kênh<br>đưa về một mẫu chung]
    C --> D[Gộp 3 kênh, sắp theo thời gian]
    D --> E[OrderProcessor<br>xử lý từng lượt gửi]
    E --> DB
    DB --> F[Trang web: tồn kho, đơn hàng,<br>đơn bị từ chối, sự kiện bị bỏ qua,<br>cảnh báo, doanh thu]
```

`OrderProcessor` xử lý mỗi lượt gửi trong một transaction có khoá dòng tồn:

| Lượt gửi | Tình trạng đơn | Kết quả |
|---|---|---|
| Đơn mới | Chưa có, đủ tồn | Trừ tồn, lưu đơn |
| Đơn mới | Chưa có, thiếu bất kỳ dòng nào | Từ chối cả đơn, không trừ tồn |
| Đơn mới | Đã có | Bỏ qua, không trừ lần nữa |
| Huỷ/hoàn | Đã trừ tồn | Cộng lại tồn một lần |
| Huỷ/hoàn | Bị từ chối, đã huỷ/hoàn hoặc chưa từng có | Không cộng |
| Đơn mới | Lượt huỷ/hoàn đã tới trước | Lưu là đã huỷ/hoàn, không trừ tồn |

Mọi lượt gửi đều được ghi vào `import_log`, mọi lần tồn thay đổi ghi vào
`stock_movements`. Database có `CHECK (qty >= 0)` nên tồn không thể âm.
Chạy lại lệnh nạp không làm đổi tồn.

## Code nằm ở đâu

| Phần | Vị trí |
|---|---|
| Chuẩn hoá đơn từng kênh | `app/Channels` |
| Quy tắc trừ/cộng tồn | `app/Services/OrderProcessor.php` |
| Lệnh nạp đơn | `app/Console/Commands/ImportOrders.php` |
| Bảng, view cảnh báo và doanh thu | `database/migrations` |
| Trang web | `app/Http/Controllers`, `resources/views` |
| Hai chương trình tính lại kết quả | `verification` |
| Test từng quy tắc và dữ liệu mẫu | `tests`, báo cáo ở [docs/unit-test.md](docs/unit-test.md) |

## Kết quả với dữ liệu mẫu

250 lượt gửi, 210 đơn: 187 đơn được nhận, **23 đơn bị từ chối**. Có 12 lượt gửi trùng,
23 đơn được cộng lại tồn (16 huỷ, 7 hoàn) và **4 cảnh báo**: SP005, SP011 ở cả hai kho.
Số liệu khớp với `tests/expected.json` và chưa đối chiếu với đáp án của công ty. File này được tính từ dữ liệu
gốc bằng `verification/make_expected.py`, rồi đối chiếu lại bằng chương trình thứ hai `verification/calc.py`
(không tính doanh thu). Cả hai do AI viết, độc lập với nhau, không dùng code Laravel. Chạy bằng Python 3:

```
python verification/calc.py
python verification/make_expected.py database/data ket-qua.json
```

Tồn cuối kỳ:

| Mã | Sản phẩm | Hà Nội | Hồ Chí Minh |
|---|---|---:|---:|
| SP001 | Quạt điều hoà 40L | 18 | 24 |
| SP002 | Quạt điều hoà 60L | 36 | 16 |
| SP003 | Quạt đứng 5 cánh | 20 | 14 |
| SP004 | Quạt tháp | 24 | 36 |
| SP005 | Máy hút ẩm 12L | 0 | 0 |
| SP006 | Máy hút ẩm 20L | 39 | 39 |
| SP007 | Máy sưởi dầu 11 lá | 32 | 42 |
| SP008 | Máy sưởi gốm | 27 | 25 |
| SP009 | Nồi chiên không dầu 6L | 40 | 36 |
| SP010 | Nồi chiên không dầu 12L | 11 | 32 |
| SP011 | Bếp từ đôi | 0 | 0 |
| SP012 | Bếp từ đơn | 37 | 26 |
| SP013 | Máy lọc không khí | 30 | 11 |
| SP014 | Máy xay sinh tố | 19 | 16 |
| SP015 | Ấm siêu tốc 1.8L | 14 | 29 |
| SP016 | Nồi cơm điện 1.8L | 35 | 35 |
| SP017 | Máy hút bụi cầm tay | 20 | 24 |
| SP018 | Bàn là hơi nước | 16 | 15 |
| SP019 | Lò vi sóng 25L | 16 | 9 |
| SP020 | Máy làm sữa hạt | 18 | 31 |

## Cách hiểu những điểm đề không nói rõ

- Giờ trong file website không ghi múi giờ, được hiểu là giờ Việt Nam. Shopee (UTC) và TikTok
  (+07:00) cũng được đổi về giờ Việt Nam trước khi sắp xếp.
- Cảnh báo là mọi mã đang dưới mức tối thiểu tại từng kho, kể cả mã đã thấp từ đầu kỳ.
- Đơn đã bị từ chối mà gửi lại thì vẫn bị từ chối.
- Lượt huỷ/hoàn tới trước lượt tạo: đơn coi như đã huỷ/hoàn, không trừ tồn. Dữ liệu mẫu không có trường hợp này.
- Trạng thái, kho hoặc mã lạ: không đổi tồn, ghi lỗi vào `import_log`.
- Giá phải là số nguyên, dạng số hoặc chuỗi đều được. Giá viết kiểu khác như `"3,290,000"` bị ghi lỗi,
  không tự đoán.
- Doanh thu tính theo ngày đặt, không tính đơn bị từ chối, huỷ, hoàn.
- Thứ tự thời gian chỉ đúng trong một lần nạp; đơn cũ đến ở lần sau được xử lý sau.

## Triển khai

1. Trên máy: điền Supabase vào `.env`, **đổi `DEMO_PASSWORD`**, rồi chạy
   `php artisan migrate --seed --force` và `php artisan orders:import` (rất chậm nếu database ở xa, xem dưới).
2. Trên Render hoặc host chạy Docker: tạo Web Service từ `Dockerfile`, đặt `APP_KEY`, `APP_URL`,
   các biến `DB_*`, `SESSION_DRIVER=database`, `CACHE_STORE=file`.

Bản chạy thử đặt web ở Render, database ở Supabase châu Âu. Lần nạp dữ liệu từ Việt Nam mất khoảng
40 phút do độ trễ mạng; cùng lệnh đó trên máy mất khoảng 2 giây. Nếu làm lại, nên tạo database ở vùng
gần người dùng, ví dụ Singapore.

## Phần AI làm và phần tự kiểm tra

**AI (Claude Code):** phân tích đề, viết mã nguồn, test, tài liệu và nội dung Facebook
([docs/facebook.md](docs/facebook.md)). Các lỗi test tìm ra và cách sửa ở [docs/unit-test.md](docs/unit-test.md).
Quy tắc giao cho AI ở [CLAUDE.md](CLAUDE.md).

**Tự làm và tự kiểm tra:**

- Chọn Laravel thay cho phương án Angular mà AI đề xuất, duyệt phương án trước khi cho viết code.
- Nêu rủi ro lệch múi giờ giữa 3 kênh và yêu cầu kiểm tra lại: giờ của 210 đơn đều đúng.
- Nhận ra SP005 và SP011 chỉ có 3 cái mỗi kho và cả 23 đơn bị từ chối đều do hai mã này, yêu cầu
  kiểm tra luật "từ chối cả đơn, không trừ phần nào". Kết quả: 19 đơn có thêm mã còn đủ hàng nhưng
  không mã nào bị trừ tồn. Đã thêm test cho trường hợp này (E06).
- Nêu 4 đơn đã bị từ chối rồi mới huỷ/hoàn (`WEB-0008`, `5800000042`, `261200075SPX`, `261200093SPX`),
  yêu cầu kiểm tra không được cộng tồn. Kết quả: cả 4 đơn đều đúng; AI tìm thêm đơn thứ năm cùng loại
  là `5800000061`, cũng đúng. Đã thêm test cho cả 5 đơn (E07).
- Nêu rủi ro đơn gửi trùng chỉ cách nhau 1 phút, và bản trùng của `5800000046` trùng đúng giờ với một đơn
  khác. Kết quả: cả 12 đơn gửi trùng chỉ trừ tồn một lần; đơn cùng giờ là `5800000047` vẫn được nhận.
  Đã thêm test cho hai trường hợp này (E08, E09).
- Nêu rủi ro file CSV có BOM và TikTok để giá ở dạng chuỗi. Kết quả: đọc đúng đủ 20 mã; giá của cả 153
  dòng sản phẩm TikTok được đổi sang số, tổng tiền khớp file gốc. Đã thêm test (D05, E10).
- Đưa ra danh sách 7 nhóm test cần có (so với `tests/expected.json`, nạp lại, tồn sau từng sự kiện, dữ liệu
  lạ, chạy song song, doanh thu, trang web) và yêu cầu cố tình phá 4 quy tắc để thử test. AI viết test.
  Kết quả: 158 test đạt, cả 4 quy tắc bị phá đều có test báo lỗi
  ([bảng kết quả](docs/unit-test.md#4-cố-tình-phá-quy-tắc-mutation-test-thủ-công)).
- Hỏi trường hợp lượt huỷ tới trước lượt tạo. Kết quả: code cũ vẫn trừ tồn cho đơn đã huỷ. Duyệt cách sửa,
  AI sửa code và thêm test (C13, C14, B26, B27).
- Tạo và cấu hình GitHub, Supabase, Render; đăng nhập và thử tìm kiếm trên web thật.

**Tổng thời gian thực làm:** _chưa điền_
