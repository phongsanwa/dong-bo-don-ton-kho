# Quy tắc cho dự án

Laravel 12, Blade, PostgreSQL. Nạp đơn 3 kênh, trừ/cộng tồn 2 kho, xem trên web.
Ưu tiên: chạy đúng, an toàn, dễ đọc. Không thêm tính năng ngoài yêu cầu.

## Làm việc với SRS
- docs/SRS.md là nguồn chuẩn duy nhất về yêu cầu. Khi prompt nhắc mã (FR-xx, BR-xx, IF-xx,
  NFR-xx, AC-xx, AS-xx), đọc đúng mục đó trong SRS trước khi làm.
- Code khác SRS: không tự chọn bên đúng. Báo "code làm X, SRS ghi Y" và chờ tôi quyết.
- Gặp tình huống SRS chưa nói: không tự đặt quy tắc. Đề xuất một dòng AS-xx mới và chờ duyệt.
- "Xong" nghĩa là: AC liên quan có test, test pass, golden test vẫn khớp tests/expected.json.
- Test chỉ chạy trên DB test (dong_bo_test, đặt trong phpunit.xml), không bao giờ chạy trên Supabase production.
- Không sửa tests/expected.json hay database/data/ để cho khớp.
- Mỗi commit ghi mã yêu cầu, ví dụ: "fix(FR-12): bỏ mã khỏi danh sách khi tồn hồi lại".

## Quy tắc nghiệp vụ (không được phá)

1. Gộp cả 3 kênh, xử lý theo thứ tự thời gian. Trùng giờ: Shopee, TikTok, Website.
2. Một đơn được xác định bằng kênh + mã đơn. Gửi lại nhiều lần chỉ trừ tồn một lần.
3. Thiếu tồn ở bất kỳ dòng nào: từ chối cả đơn, không trừ dòng nào, ghi lý do. Tồn không bao giờ âm.
4. Huỷ/hoàn chỉ cộng lại tồn một lần, và chỉ khi đơn đã trừ tồn. Đơn bị từ chối thì không cộng.
5. Lượt huỷ/hoàn tới trước lượt tạo: lưu đơn là đã huỷ/hoàn, không trừ tồn.
6. Cảnh báo khi tồn **nhỏ hơn** mức tối thiểu, xét riêng từng kho. Cảnh báo không chặn bán.

## Thời gian

Mọi thời gian đổi về `Asia/Ho_Chi_Minh` trong `app/Channels` trước khi sắp xếp.
Shopee là Unix timestamp (UTC), TikTok có sẵn múi giờ, Website không ghi múi giờ nên hiểu là giờ Việt Nam.
Với dữ liệu mẫu, lệch múi giờ không làm đổi tồn cuối kỳ và số đơn bị từ chối, chỉ lộ ra ở giờ đặt,
lý do từ chối và doanh thu theo ngày. Vì vậy phải so cả các phần này.

## Quy ước code

- Khác biệt giữa các kênh chỉ nằm trong `app/Channels`. Phần còn lại chỉ dùng `OrderEvent`.
- Tồn chỉ thay đổi qua `OrderProcessor`, trong transaction có khoá dòng. Trang web chỉ đọc.
- Giữ ràng buộc ở database (`CHECK (qty >= 0)`, `UNIQUE (channel, external_id)`), không chỉ kiểm tra bằng PHP.
- Dữ liệu hỏng: ghi `import_log` với kết quả `invalid` và chạy tiếp, không làm dừng cả lượt nạp.
- Bảng mới phải bật RLS, vì Supabase mở API công khai.
- Giao diện, tài liệu và chú thích viết bằng tiếng Việt. CSS thuần ở `public/css/app.css`, không có bước build.

## Kiểm tra trước khi commit

- `php artisan test` và `vendor/bin/pint --test` phải đạt. Sửa lỗi nào thì thêm test cho lỗi đó.
- Test xoá sạch database, nên `phpunit.xml` luôn trỏ về máy. Không đổi sang database trong `.env`.
- Số liệu mẫu phải giữ nguyên: 23 đơn bị từ chối, 4 cảnh báo (xem `SampleDataTest`, `GoldenTest`).
- `tests/expected.json` tính bằng chương trình riêng. Test đỏ thì xem lại code, không sửa file này.

## An toàn

- Không commit `.env`, mật khẩu, khoá. Không in chúng ra log hay tài liệu.
- Không chạy `migrate:fresh` hoặc xoá dữ liệu trên Supabase khi chưa được người phụ trách đồng ý.
