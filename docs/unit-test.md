# Báo cáo unit test

| | |
|---|---|
| Ngày chạy | 15/12/2026 |
| Môi trường | PHP 8.2.12, Laravel 12, PHPUnit 11.5, PostgreSQL 17 |
| Lệnh chạy | `php artisan test` |
| Lần chạy đầu | 123 test: 104 đạt, **19 không đạt** |
| Sau khi sửa | 126 test: **126 đạt**, 0 không đạt |
| Lần chạy mới nhất (16/12/2026) | 177 test: **177 đạt**, thêm B26 đến B30, thêm C08 đến C18, D05, E06 đến E12, F11 đến F14, G04, G05, H01 đến H07 |

19 test không đạt đều do lỗi trong mã nguồn, đã sửa và chạy lại. Ba test thêm ở lần
sau kiểm tra một lỗi nữa tìm thấy trong lúc sửa (V5).

## 1. Các case gặp vấn đề

| Mã | Case | Vấn đề khi chạy | Nguyên nhân | Cách sửa | Test | Hiện tại |
|---|---|---|---|---|---|---|
| V1 | Mã đơn, trạng thái hoặc kho là mảng; danh sách sản phẩm là chữ (cả 3 kênh) | `TypeError`. Một lượt gửi hỏng làm **dừng cả lệnh nạp** | Adapter dùng giá trị trước khi kiểm tra kiểu | Kiểm tra kiểu trong `ChannelAdapter`; lượt hỏng ghi vào `import_log`, các đơn khác chạy tiếp | 13 | Đạt |
| V2 | Mã đơn rỗng (cả 3 kênh) | Vẫn nhận đơn. Các đơn rỗng sau đó bị coi là gửi trùng | Chỉ kiểm tra `null` | Mã rỗng được coi là thiếu mã đơn | 3 | Đạt |
| V3 | Ngày không tồn tại, ví dụ `31/02/2026` (TikTok, website) | Nhận đơn và hiểu thành 03/03, làm sai thứ tự xử lý | PHP tự đẩy ngày sang tháng sau, chỉ để lại cảnh báo | Có cảnh báo khi đọc ngày thì báo lỗi | 2 | Đạt |
| V4 | Mở trang tồn kho với `?q[]=x` | Lỗi 500 | Không kiểm tra kiểu của ô tìm kiếm | Kiểm tra `q` là chuỗi, tối đa 50 ký tự | 1 | Đạt |
| V5 | Số lượng là `true` (cả 3 kênh) | Được hiểu là 1 | `filter_var(true)` của PHP trả về 1 | Từ chối giá trị đúng/sai | 3 (thêm sau) | Đạt |
| V6 | Lượt huỷ/hoàn tới trước lượt tạo | Đơn khách đã huỷ vẫn được nhận và trừ tồn | Lượt huỷ chưa có đơn bị bỏ qua, không được xem lại khi lượt tạo tới | Lưu loại lượt gửi trong `import_log`; lượt tạo tới sau thì lưu đơn là đã huỷ/hoàn | 3 (thêm sau) | Đạt |

Không case nào ở trên xuất hiện trong dữ liệu mẫu, nên kết quả dữ liệu mẫu không đổi
trước và sau khi sửa.

## 2. Các case đạt

Cột "Ghi chú" đánh dấu case từng gặp vấn đề. Các case còn lại đạt ngay lần đầu.

### 2.1. Chuẩn hoá đơn từng kênh: `ChannelAdapterTest` (75 test)

| Mã | Case | Kết quả mong đợi | Số test | Ghi chú |
|---|---|---|---|---|
| A01 | Cùng một đơn ở 3 cấu trúc khác nhau | Ra cùng một mẫu chung | 1 | |
| A02 | Trạng thái huỷ và hoàn của từng kênh | Nhận đúng loại | 1 | |
| A03 | Website gửi `05/12/2026` | Hiểu là 5 tháng 12 | 1 | |
| A04 | TikTok gửi giờ ở múi giờ khác | Đổi về giờ Việt Nam | 1 | |
| A05 | Mã đơn: thiếu, rỗng, là mảng | Báo lỗi | 9 | V1, V2 |
| A06 | Trạng thái: lạ, thiếu, là mảng | Báo lỗi | 9 | V1 |
| A07 | Kho: lạ, thiếu, là mảng | Báo lỗi | 9 | V1 |
| A08 | Thời gian: thiếu, là chữ | Báo lỗi | 6 | |
| A09 | Sản phẩm: danh sách rỗng, danh sách là chữ, dòng là chữ, thiếu mã | Báo lỗi | 12 | V1 |
| A10 | Số lượng: bằng 0, âm, lẻ, thiếu, là `true` | Báo lỗi | 15 | V5 |
| A11 | Giá: âm, là chữ | Báo lỗi | 6 | |
| A12 | Website: ngày 31/02, tháng 13, giờ 25 | Báo lỗi | 3 | V3 |
| A13 | TikTok: ngày 31/02, thiếu múi giờ | Báo lỗi | 2 | V3 |

### 2.2. Quy tắc trừ và cộng tồn: `OrderProcessorTest` (37 test)

| Mã | Case | Kết quả mong đợi |
|---|---|---|
| B01 | Đơn mới, đủ tồn | Chỉ trừ tồn ở kho của đơn |
| B02 | Đơn mới gửi trùng | Chỉ trừ một lần |
| B03 | Trùng mã đơn nhưng khác kênh | Là hai đơn khác nhau |
| B04 | Một dòng thiếu tồn | Từ chối cả đơn, không trừ dòng nào, có nhật ký |
| B05 | Nhiều mã cùng thiếu | Liệt kê đủ các mã thiếu |
| B06 | Đơn bị từ chối gửi lại khi đã có hàng | Vẫn bị từ chối |
| B07 | Đơn lấy đúng sản phẩm cuối cùng | Nhận đơn, tồn về 0 |
| B08 | Một mã nằm ở hai dòng | Kiểm tra theo tổng số lượng |
| B09 | Huỷ hoặc hoàn đơn đã trừ tồn, gửi hai lần | Cộng lại đúng một lần |
| B10 | Hoàn sau khi đã huỷ | Không cộng thêm |
| B11 | Huỷ đơn đã bị từ chối | Không cộng |
| B12 | Hoàn đơn đã bị từ chối | Không cộng |
| B13 | Huỷ đơn chưa từng có | Không cộng |
| B14 | Gửi lại đơn mới sau khi đã huỷ | Không trừ lại |
| B15 | Lượt huỷ ghi số lượng khác đơn gốc | Cộng theo số đã trừ |
| B16 | Đơn huỷ nhả hàng, đơn khác mua | Đơn sau được nhận |
| B17 | Mã sản phẩm không có trong kho | Báo lỗi, không đổi gì |
| B18 | Lưu tổng tiền, dòng hàng, thời gian | Đúng như đơn |
| B19 | Mỗi lượt gửi | Có một dòng trong `import_log` |
| B20 | Mỗi lần tồn thay đổi | Có một dòng trong `stock_movements` |
| B21 | Lỗi giữa chừng | Hoàn tác toàn bộ |
| B22 | Cố ghi tồn âm vào database | Database từ chối |
| B23 | Cố lưu hai đơn cùng kênh, cùng mã | Database từ chối |
| B24 | Tồn bằng mức tối thiểu, rồi xuống dưới | Chỉ cảnh báo khi xuống dưới |
| B25 | Tồn tăng lại sau khi huỷ | Hết cảnh báo |
| B26 | Huỷ, hoàn tới trước; sau đó tạo, tạo lại, huỷ lại | Đơn đã huỷ, tồn không đổi lần nào |
| B27 | Huỷ tới trước ở Shopee, đơn cùng mã ở website | Đơn website vẫn được nhận |
| B28 | Đơn hai mã, đủ tồn (AC-01) | Mỗi mã giảm đúng số lượng của dòng đó |
| B29 | Lượt huỷ/hoàn ghi kho khác kho lúc tạo (AC-04, AS-06) | Cộng lại vào kho đã trừ |
| B30 | 8 trường hợp giữ nguyên trạng thái: dòng 6, 7, 8, 9, 12 của Bảng chuyển trạng thái trong SRS | Trạng thái và tồn không đổi, nhật ký có lý do |

### 2.3. Lệnh nạp đơn: `ImportOrdersTest` (18 test)

| Mã | Case | Kết quả mong đợi | Ghi chú |
|---|---|---|---|
| C01 | 3 kênh cùng mua sản phẩm cuối | Kênh đặt sớm nhất được nhận | |
| C02 | Lượt huỷ nằm trước lượt đặt trong file | Vẫn xử lý theo thời gian | |
| C03 | 3 kênh trùng thời gian | Theo thứ tự Shopee, TikTok, website | |
| C04 | File lẫn lượt gửi hỏng | Ghi lỗi, giữ nguyên nội dung gốc, đơn tốt vẫn chạy | V1 |
| C05 | File có ký tự BOM | Đọc được | |
| C06 | Một file hỏng hoặc sai cấu trúc | Không xử lý đơn nào | |
| C07 | File rỗng | Chạy bình thường | |
| C08 | Mã sản phẩm, kho, trạng thái lạ ở cả 3 kênh | 9 lượt ghi lỗi `invalid`, đơn tốt vẫn chạy | |
| C09 | Huỷ hai lần, hoàn sau huỷ, huỷ đơn chưa từng tạo | Cộng lại một lần, các lượt sau ghi `ignored` kèm lý do | |
| C10 | Doanh thu của đơn lúc 00:30 giờ Việt Nam (17:30 UTC hôm trước) | Tính vào ngày Việt Nam, bỏ đơn từ chối, huỷ, hoàn | |
| C11 | Ba đơn cùng giờ tranh một sản phẩm, đưa file theo thứ tự ngược | Shopee vẫn được nhận | |
| C12 | Danh sách file thiếu kênh, trùng kênh hoặc tên lạ | Không xử lý đơn nào | |
| C13 | Huỷ có giờ sớm hơn lượt tạo, cùng một lần nạp | Đơn đã huỷ, không trừ tồn, không tính doanh thu | V6 |
| C14 | Hoàn được nạp trước, lượt tạo tới ở lần nạp sau | Đơn đã hoàn, không trừ tồn, không tính doanh thu | V6 |
| C15 | Nạp lại 3 đơn: đã nhận, đã huỷ, bị từ chối (AC-08) | Tồn, trạng thái từng đơn, danh sách tồn thấp không đổi | |
| C16 | Trang đơn hàng với đơn của 3 kênh (AC-09) | Hiện đúng giờ Việt Nam | |
| C17 | Huỷ/hoàn tới trước, xem trên trang đơn hàng (AC-10) | Chưa hiện khi chưa có lượt tạo; sau đó là Đã huỷ hoặc Đã hoàn | |
| C18 | Huỷ/hoàn vào ngày khác ngày đặt (AC-13) | Doanh thu ngày đặt giảm, ngày huỷ/hoàn không đổi | |

### 2.4. Nạp tồn đầu kỳ: `SeederTest` (5 test)

| Mã | Case | Kết quả mong đợi |
|---|---|---|
| D01 | Nạp file mẫu | 20 sản phẩm, 40 dòng tồn |
| D02 | Nạp lại khi tồn đã thay đổi | Giữ tồn hiện tại |
| D03 | Tạo tài khoản demo hai lần | Một tài khoản, mật khẩu được băm |
| D04 | Không cấu hình tài khoản demo | Không tạo tài khoản |
| D05 | Hai file CSV có BOM ở đầu | Cột `ma_sp` đọc đúng, đủ SP001 đến SP020 |

### 2.5. Toàn bộ dữ liệu mẫu: `SampleDataTest` (12 test)

| Mã | Case | Kết quả mong đợi |
|---|---|---|
| E01 | Nạp 250 lượt gửi | Đúng tồn cuối kỳ của 20 mã, 187 đơn nhận, 23 từ chối |
| E02 | Cảnh báo cuối kỳ | SP005, SP011 ở cả hai kho |
| E03 | Cộng sổ `stock_movements` | Bằng tồn hiện tại |
| E04 | Nạp lại toàn bộ lần hai | Tồn và số đơn không đổi |
| E05 | Thiếu file | Không xử lý đơn nào |
| E06 | SP005, SP011 chỉ có 3 cái mỗi kho | Cả 23 đơn bị từ chối đều do 2 mã này; 19 đơn có thêm mã đủ hàng nhưng không mã nào bị trừ tồn |
| E07 | Huỷ/hoàn 5 đơn đã bị từ chối: `WEB-0008`, `5800000042`, `5800000061`, `261200075SPX`, `261200093SPX` | Vẫn là đơn bị từ chối, không cộng tồn |
| E08 | 12 đơn gửi trùng, cách nhau từ 1 phút (`261200026SPX`) đến 30 phút (`WEB-0002`) | Mỗi đơn chỉ trừ tồn một lần |
| E09 | Bản trùng của `5800000046` đến cùng lúc với đơn `5800000047` (17:10) | Bỏ qua bản trùng, vẫn nhận đơn kia |
| E10 | TikTok gửi giá dạng chuỗi, cả 153 dòng sản phẩm | Đổi sang số, tổng tiền đúng, giá khớp bảng giá |
| E11 | So nội dung gốc trong `import_log` với 3 file đầu vào | Đủ 250 lượt, giống từng trường và kiểu dữ liệu |
| E12 | Mở liên kết "9 đơn" ở ô 01/12 – Shopee của trang doanh thu (AC-15) | Đúng 9 đơn đã nhận, cộng lại bằng 59.340.000 ₫ |

Số mong đợi lấy từ một bản mô phỏng viết riêng, không phải đáp án của công ty.

### 2.6. Trang web và đăng nhập: `DashboardTest` (14 test)

| Mã | Case | Kết quả mong đợi | Ghi chú |
|---|---|---|---|
| F01 | Chưa đăng nhập mở các trang | Chuyển về trang đăng nhập | |
| F02 | Đăng nhập sai, đúng, đăng xuất | Đúng từng trường hợp | |
| F03 | Đăng nhập sai quá 10 lần một phút | Bị chặn tạm thời | |
| F04 | Mở các trang khi chưa có dữ liệu | Không lỗi | |
| F05 | Mở các trang sau khi nạp dữ liệu mẫu | Hiện đúng dữ liệu | |
| F06 | Lọc đơn theo mã, kênh, kho, trạng thái | Chỉ hiện đơn phù hợp | |
| F07 | Tham số trên địa chỉ bị sai | Không lỗi 500 | V4 |
| F08 | Có 26 đơn | Chia thành 2 trang | |
| F09 | Doanh thu | Theo ngày Việt Nam, bỏ đơn từ chối, huỷ, hoàn | |
| F10 | Mã đơn chứa mã HTML | Hiện thành chữ, không chạy | |
| F11 | Trang đơn bị từ chối với dữ liệu mẫu | Đủ 23 dòng, lý do từng đơn khớp `expected.json` | |
| F12 | Trang sự kiện bị bỏ qua với dữ liệu mẫu (AC-14) | 12 bản trùng khớp `expected.json`; 5 lượt huỷ/hoàn đúng giờ, loại và lý do | |
| F13 | Lọc đơn theo ngày đặt, có đơn lúc 23:59 và 00:00 | Chỉ hiện đơn của ngày đó theo giờ Việt Nam | |
| F14 | Lọc ngày, kênh, trạng thái rồi sang trang 2 | Giữ nguyên bộ lọc | |

### 2.7. So với `tests/expected.json`: `GoldenTest` (14 test)

`expected.json` được tính bằng `verification/make_expected.py`, đọc thẳng file gốc, không lấy từ kết quả
của dự án và không phải đáp án của công ty.

| Mã | Case | Kết quả mong đợi |
|---|---|---|
| H01 | Kích thước của `expected.json` | 250 sự kiện, 40 dòng tồn, 23 đơn từ chối, 12 bản trùng, 4 cảnh báo |
| H02 | Nạp toàn bộ dữ liệu | Khớp từng dòng tồn, từng đơn từ chối (giờ, lý do), bản trùng, cảnh báo, doanh thu theo ngày |
| H03 | Nạp hai lần | Kết quả và số dòng sổ kho không đổi |
| H04 | Đọc 3 file theo cả 6 thứ tự | Kết quả không đổi |
| H05 | Đảo ngược các lượt trong từng file | Kết quả không đổi |
| H06 | Sau từng sự kiện trong 250 sự kiện | Không tồn âm; tồn = đầu kỳ + tổng `stock_movements` |
| H07 | Ghi tồn âm thẳng vào database bằng 3 cách | Database từ chối |

H04 gọi lệnh `orders:import --file=...` thật với từng thứ tự file.

## 3. Kiểm tra chạy song song

G04 và G05 nằm trong `php artisan test` (`ConcurrencyTest`): chạy hai lệnh `orders:import` thật, giữ khoá
tồn tới khi cả hai cùng chờ rồi mới thả. Test in giờ bắt đầu, kết thúc của từng tiến trình.
G01 đến G03 làm thủ công.

| Mã | Case | Kết quả | |
|---|---|---|---|
| G01 | 3 lệnh nạp dữ liệu mẫu cùng lúc | Tồn và số đơn giống hệt chạy một lần | Đạt |
| G02 | 4 tiến trình cùng gửi một đơn rồi cùng huỷ, lặp 30 lần | 30 đơn, trừ 30 lần, cộng lại 30 lần | Đạt |
| G03 | 4 tiến trình tranh 3 sản phẩm cuối | Đúng 3 đơn được nhận, tồn về 0 | Đạt |
| G04 | 2 tiến trình cùng xử lý một đơn | Trừ tồn một lần | Đạt |
| G05 | 2 đơn tranh SP005 cuối cùng | 1 đơn được nhận, 1 đơn bị từ chối, tồn về 0 | Đạt |

## 4. Cố tình phá quy tắc (mutation test thủ công)

Ngày 16/12/2026: mỗi lần phá một quy tắc trong code, chạy cả 172 test rồi hoàn tác bằng
`git checkout -- <file>`. Mọi lần phá đều bị phát hiện. Riêng BR-03 chiều
huỷ sau hoàn lúc đầu không test nào đỏ; đã thêm một trường hợp vào B30 (dòng 9) rồi phá lại, lần này chạy 173 test.

| Quy tắc | Cách phá | Số test đỏ | Test bắt rõ nhất |
|---|---|---:|---|
| Chặn trùng (BR-02) | Bỏ kiểm tra đơn đã có | 33 | `test_duplicate_order_takes_stock_once` |
| Chặn trùng (BR-02) | Đơn trùng vẫn trừ tồn | 33 | `test_rejected_order_stays_rejected_when_sent_again` |
| Không cộng khi huỷ đơn bị từ chối (FR-10) | Cộng tồn cho cả đơn bị từ chối | 19 | `test_cancelling_a_rejected_order_does_not_restock` |
| Giờ website +07:00 (NFR-01) | Hiểu giờ website là UTC | 15 | `test_three_channels_become_the_same_event` |
| Từ chối cả đơn (FR-08) | Vẫn trừ các mã còn đủ hàng | 14 | `test_order_is_rejected_whole_when_one_line_is_short` |
| Trùng giờ: Shopee, TikTok, Website (FR-03) | Chỉ sắp theo thời gian, theo thứ tự đọc file | 1 | `test_file_order_does_not_change_who_wins_a_tie` |
| Cộng lại tối đa một lần (BR-03) | Cộng lần hai khi **hoàn sau huỷ** | 3 | `test_return_after_cancel_does_not_restock_again` |
| Cộng lại tối đa một lần (BR-03) | Cộng lần hai khi **huỷ sau hoàn** | 1 (lúc đầu 0) | `test_event_that_keeps_the_state_is_logged_with_a_reason` (dòng 9) |
| Xử lý đồng thời (BR-06) | Bỏ cả khoá theo đơn và khoá dòng tồn | 2 | `test_only_one_of_two_orders_gets_the_last_sp005` |
| Xử lý đồng thời (BR-06) | Chỉ bỏ khoá theo đơn | 1 | `test_two_processes_with_the_same_order_take_stock_once` |
| Xử lý đồng thời (BR-06) | Chỉ bỏ khoá dòng tồn | 1 | `test_only_one_of_two_orders_gets_the_last_sp005` |
| Bỏ khỏi danh sách khi tồn hồi lại (FR-12) | Giữ cặp (mã, kho) đã từng xuống dưới mức tối thiểu | 1 | `test_alert_disappears_after_restock` |
| Huỷ/hoàn tới trước lượt tạo (AS-04) | Quên lượt huỷ/hoàn, vẫn trừ tồn | 5 | `test_order_cancelled_before_it_was_created_takes_no_stock` |
| Lượt tạo đầu của đơn Huỷ trước khi tạo (FR-07) | Coi là bản trùng, không lưu đơn | 5 | `test_order_closed_before_creation_is_shown_as_cancelled_or_returned` |
| Lượt tạo đầu của đơn Huỷ trước khi tạo (FR-07) | Vẫn lưu đơn, chỉ ghi nhật ký là bản trùng | 3 | `test_events_after_an_early_cancel_never_move_stock` |
| Doanh thu chỉ tính đơn còn hiệu lực (FR-18) | Tính cả đơn đã huỷ | 14 | `test_closing_an_order_later_lowers_revenue_of_the_day_it_was_placed` |

- Các quy tắc đã thử trước đây được chạy lại trên 172 test, nên số test đỏ khác lần đo cũ trên 158 test.
  Cách phá "Đơn trùng vẫn trừ tồn" được viết lại nên không so trực tiếp được với số cũ (21).
- Khi bỏ kiểm tra trùng hoặc bỏ khoá, database vẫn chặn bằng `UNIQUE (channel, external_id)` và ràng buộc
  tồn không âm: lệnh nạp báo lỗi và dừng, không trừ tồn sai. Test đỏ vì lệnh nạp phải chạy xong bình thường.
- Khi sai giờ website, `SampleDataTest` không phát hiện được vì tồn cuối kỳ không đổi. Phải so giờ đặt,
  lý do từ chối và doanh thu theo ngày mới thấy.
- Dữ liệu mẫu không phát hiện được lỗi ở BR-03, BR-06, FR-12, AS-04 và FR-07; chỉ test tự dựng bắt được.

## 5. Chưa có test tự động

- Bản chạy trên Render và Supabase chỉ kiểm tra thủ công.
- Giao diện trên trình duyệt chỉ xem thủ công, chưa có test tự động.
