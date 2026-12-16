# Đồng bộ đơn hàng và tồn kho đa kênh

Nạp đơn từ Shopee, TikTok Shop và website, trừ/cộng tồn ở 2 kho Hà Nội và
Hồ Chí Minh, xem kết quả trên web. Dùng Laravel 12, Blade, PostgreSQL.

- **Chạy thử:** https://dong-bo-don-ton-kho.onrender.com (tài khoản demo gửi trong email).
  Máy chủ miễn phí ngủ khi không có người dùng, lần mở đầu có thể chờ khoảng một phút.
- **Đặc tả yêu cầu (SRS):** [docs/SRS.md](docs/SRS.md), [bản soạn thảo trên Google Docs](https://docs.google.com/document/d/1iEyXgSkZpW2-ykdB5k50w0Il9cKkxkTAdEhCUh0uNL8/edit)
- **Thiết kế kỹ thuật:** [docs/DESIGN.md](docs/DESIGN.md)

## Cách chạy

**Cần có:** PHP 8.2 trở lên đã bật `pdo_pgsql`, Composer, và Docker hoặc một dự án Supabase.
Với XAMPP: bỏ dấu `;` trước `extension=pdo_pgsql` trong `php.ini`.

1. Lấy mã nguồn, cài thư viện và tạo cấu hình:

   ```
   git clone https://github.com/phongsanwa/dong-bo-don-ton-kho.git
   cd dong-bo-don-ton-kho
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

5. Chạy test:

   ```
   php artisan test
   ```

   Test luôn dùng database `dong_bo_test` trên máy (đặt trong `phpunit.xml`), không dùng database trong `.env`.
   `docker compose` đã tạo sẵn database này.

| Việc khác | Lệnh |
|---|---|
| Nạp file đơn ở thư mục khác | `php artisan orders:import {thư mục}` |
| Chỉ rõ từng file (đủ 3 file, thứ tự tuỳ ý) | `php artisan orders:import --file=a/don_web.json --file=b/don_shopee.json --file=c/don_tiktok.json` |
| Xoá hết và làm lại từ đầu | `php artisan migrate:fresh --seed` |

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

Số liệu ở mục này lấy từ [tests/expected.json](tests/expected.json), chưa đối chiếu với đáp án của công ty.

**23 đơn bị từ chối** vì thiếu tồn, 12 lượt gửi trùng bị bỏ qua, 4 cặp (mã, kho) dưới mức tối thiểu
(SP005 HCM, SP005 HN, SP011 HCM, SP011 HN).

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

## Đối chiếu kết quả

Thư mục `verification` có hai chương trình Python 3 tính lại kết quả từ dữ liệu gốc. Cả hai do AI viết, độc lập
với nhau, không dùng code Laravel và không cần cài thêm thư viện.

1. `make_expected.py` là chương trình đã tạo ra `tests/expected.json`. Chạy lại ra file khác rồi so;
   lệnh thứ hai không in gì nghĩa là giống hệt. So xong thì xoá `ket-qua.json`:

   ```
   python verification/make_expected.py database/data ket-qua.json
   git diff --no-index tests/expected.json ket-qua.json
   ```

2. `calc.py` in tồn cuối kỳ, đơn bị từ chối, số bản trùng và mã dưới mức tối thiểu ra màn hình, không tính doanh thu:

   ```
   python verification/calc.py
   ```

Cả hai không mô phỏng trường hợp huỷ đến trước sự kiện tạo (AS-04). Dữ liệu mẫu không có trường hợp này.

## Giả định chính

Tóm tắt, bản đầy đủ ở [SRS, mục Giả định và quyết định](docs/SRS.md#giả-định-và-quyết-định).

| Mã | Tình huống | Cách xử lý |
|---|---|---|
| AS-01 | Giờ đơn website không ghi múi giờ | Coi là giờ Việt Nam |
| AS-02 | Nhiều sự kiện trùng đúng thời điểm | Sắp theo kênh (Shopee, TikTok, website), rồi theo thứ tự trong file |
| AS-03 | Đơn đã bị từ chối được gửi lại | Coi là bản trùng, không thử trừ tồn lại |
| AS-04 | Huỷ hoặc hoàn đến trước sự kiện tạo | Lưu đơn là đã huỷ/hoàn, không trừ tồn, không tính doanh thu |
| AS-05 | Hàng hoàn có cần kiểm tra chất lượng | Không, cộng thẳng vào tồn |
| AS-06 | Kho trong sự kiện huỷ/hoàn khác kho lúc tạo | Cộng lại vào kho đã trừ |
| AS-07 | Định nghĩa doanh thu | Giá bán × số lượng của đơn còn hiệu lực, tính vào ngày tạo đơn theo giờ Việt Nam |
| AS-08 | Hoàn một phần đơn | Dữ liệu không có, mọi sự kiện hoàn là hoàn cả đơn |

Thứ tự thời gian chỉ được bảo đảm trong một lần nạp; đơn cũ đến ở lần nạp sau được xử lý sau.

## Triển khai

1. Trên máy: điền Supabase vào `.env`, **đổi `DEMO_PASSWORD`**, rồi chạy
   `php artisan migrate --seed --force` và `php artisan orders:import` (rất chậm nếu database ở xa, xem dưới).
2. Trên Render hoặc host chạy Docker: tạo Web Service từ `Dockerfile`, đặt `APP_KEY`, `APP_URL`,
   các biến `DB_*`, `SESSION_DRIVER=database`, `CACHE_STORE=file`.

Bản chạy thử đặt web ở Render, database ở Supabase châu Âu. Lần nạp dữ liệu từ Việt Nam mất khoảng
40 phút do độ trễ mạng; cùng lệnh đó trên máy mất khoảng 2 giây. Nếu làm lại, nên tạo database ở vùng
gần người dùng, ví dụ Singapore.

## Phần AI làm / phần tôi kiểm tra và sửa

### Cách làm việc

1. **Tôi phân tích đề và viết SRS.** Bản 1.0 viết sau khi có bản chạy đầu tiên, để đối chiếu lại với mã nguồn.
   Từ đó [docs/SRS.md](docs/SRS.md) là nguồn chuẩn về yêu cầu.
2. **AI đọc SRS và làm theo câu lệnh của tôi.** Quy tắc giao cho AI nằm ở [CLAUDE.md](CLAUDE.md): code khác SRS
   thì báo và chờ tôi quyết, SRS chưa nói thì đề xuất, không tự đặt quy tắc.
3. **Tôi xem diff và đối chiếu với tiêu chí nghiệm thu (AC)** rồi mới cho commit.

Ví dụ một câu lệnh, dùng để nâng SRS từ 1.3 lên 1.4 (rút gọn):

> Đọc docs/SRS.md (bản 1.3). Chỉ sửa SRS, không sửa code.
> - Thêm AC cho các FR chưa có AC: FR-05, FR-17, FR-18, viết theo dạng Cho trước / Khi / Thì.
> - Ma trận truy vết: thêm cột "Tiêu chí nghiệm thu".
> - Ghi rõ calc.py có mô phỏng AS-04 hay không. Đọc calc.py để trả lời, không đoán.
>
> Trình diff, chưa commit.

Kết quả: thêm AC-11, AC-12, AC-13; phát hiện `calc.py` không mô phỏng AS-04 và ghi thành giới hạn trong SRS.

### I. Những công việc tôi trực tiếp thực hiện

1. **Phân tích nghiệp vụ và định hướng kỹ thuật**
   - Phân tích yêu cầu, xác định phạm vi và quy tắc nghiệp vụ của hệ thống.
   - Lựa chọn công nghệ Laravel và định hướng kiến trúc triển khai.
   - Đánh giá phương án kỹ thuật trước khi cho phép AI thực hiện.
2. **Xây dựng SRS và kiểm soát AI**
   - Trực tiếp xây dựng, định nghĩa yêu cầu trong SRS bản 1.0–1.1.
   - Viết prompt và chia nhỏ công việc để AI triển khai theo từng bước.
   - Quy định SRS là nguồn chuẩn, AI không được tự ý thay đổi quy tắc nghiệp vụ hoặc `expected.json`.
   - Yêu cầu kiểm tra git diff trước khi commit và chỉ commit khi được phê duyệt.
3. **Phân tích rủi ro và thiết kế kiểm thử**
   - Chủ động xác định các tình huống rủi ro: sai múi giờ, SP005, SP011, đơn trùng, đơn bị từ chối rồi huỷ, BOM,
     giá dạng chuỗi và sự kiện đến sai thứ tự.
   - Xác định 7 nhóm kiểm thử, yêu cầu test theo từng AC và từng trạng thái đơn hàng.
   - Cung cấp `calc.py` để đối chiếu độc lập kết quả tính toán.
4. **Định hướng chức năng**
   - Đề xuất bổ sung trang Sự kiện bị bỏ qua để theo dõi các sự kiện không làm đổi tồn.
   - Đưa ra yêu cầu và kiểm tra kết quả triển khai.
5. **Triển khai và nghiệm thu**
   - Tạo và cấu hình GitHub, Supabase, Render.
   - Kiểm tra thực tế 5 trang theo NFR-03 (Load 1,28 đến 2,04 giây).
   - Kiểm tra khởi động lại máy chủ theo NFR-08.
   - Kiểm tra đăng nhập, tìm kiếm và đối chiếu với SRS.
   - Trực tiếp review code, kiểm tra logic nghiệp vụ, cấu trúc code, truy vấn database và xử lý ngoại lệ.
   - Phát hiện vấn đề, yêu cầu AI sửa và kiểm tra lại trước khi nghiệm thu.

Kết quả của một số tình huống tôi yêu cầu kiểm tra:

| Tình huống | Kết quả |
|---|---|
| Lệch múi giờ giữa 3 kênh | Giờ của 210 đơn đều đúng |
| 23 đơn bị từ chối do SP005, SP011 | 19 đơn có thêm mã còn đủ hàng nhưng không mã nào bị trừ tồn |
| Huỷ/hoàn đơn đã bị từ chối | Cả 5 đơn đều không cộng tồn |
| Đơn gửi trùng | Cả 12 bản trùng không trừ tồn lần nữa |
| Huỷ đến trước sự kiện tạo (AS-04) | Code cũ trừ tồn sai, đã sửa và thêm test |
| Cố tình phá quy tắc để thử test | Huỷ sau hoàn (BR-03) chưa có test, đã bổ sung |

### II. Những công việc AI thực hiện

AI (Claude Code) đóng vai trò hỗ trợ kỹ thuật dưới sự điều phối và kiểm duyệt của tôi, bao gồm:

1. **Phân tích kỹ thuật:** đề xuất phương án kiến trúc và công nghệ ban đầu.
2. **Phát triển mã nguồn:** xử lý đơn hàng từ 3 kênh, quy tắc tồn kho, lệnh nạp dữ liệu, database, đăng nhập và
   6 trang chức năng.
3. **Thiết kế giao diện:** xây dựng và điều chỉnh giao diện theo yêu cầu.
4. **Kiểm thử:** viết 177 test case và chạy kiểm thử các quy tắc nghiệp vụ ([báo cáo](docs/unit-test.md)).
5. **Công cụ đối chiếu:** viết `make_expected.py` và tạo `tests/expected.json`.
6. **Tài liệu:** viết README, CLAUDE.md, báo cáo kiểm thử và nội dung Facebook (trừ phần tôi trực tiếp viết).
7. **Cập nhật SRS:** điều chỉnh các phiên bản 1.2–1.8 theo phản hồi và yêu cầu của tôi.
8. **Phát hiện lỗi:** hỗ trợ tìm các lỗi đọc dữ liệu V1–V5; phát hiện đơn `5800000061` bị từ chối rồi mới huỷ và
   trường hợp huỷ sau khi hoàn chưa có test.
9. **Quản lý Git:** commit và push code sau khi được tôi phê duyệt.

### III. Bảng phân định vai trò

| Hạng mục | Tôi | AI |
|---|---|---|
| Phân tích nghiệp vụ | Chủ trì | Hỗ trợ |
| Lựa chọn công nghệ | Quyết định | Đề xuất |
| SRS | Định nghĩa yêu cầu | Hỗ trợ cập nhật |
| Prompt và quy tắc làm việc | Xây dựng, kiểm soát | Thực thi |
| Phát triển code | Review, đánh giá | Triển khai |
| Kiểm thử | Xác định tình huống, đánh giá | Viết và chạy test |
| Hạ tầng | Tạo, cấu hình | Hỗ trợ |
| Nghiệm thu | Trực tiếp thực hiện | Hỗ trợ khắc phục |
| Git | Phê duyệt | Commit, push |

## Tổng thời gian thực làm
