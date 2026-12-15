# Báo cáo unit test

| | |
|---|---|
| Ngày chạy | 15/12/2026 |
| Môi trường | PHP 8.2.12, Laravel 12, PHPUnit 11.5, PostgreSQL 17 |
| Lệnh chạy | `php artisan test` |
| Lần chạy đầu | 123 test: 104 đạt, **19 không đạt** |
| Sau khi sửa | 126 test: **126 đạt**, 0 không đạt |
| Lần chạy mới nhất (16/12/2026) | 132 test: **132 đạt**, thêm E06 đến E10 và D05 |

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

### 2.2. Quy tắc trừ và cộng tồn: `OrderProcessorTest` (25 test)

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

### 2.3. Lệnh nạp đơn: `ImportOrdersTest` (7 test)

| Mã | Case | Kết quả mong đợi | Ghi chú |
|---|---|---|---|
| C01 | 3 kênh cùng mua sản phẩm cuối | Kênh đặt sớm nhất được nhận | |
| C02 | Lượt huỷ nằm trước lượt đặt trong file | Vẫn xử lý theo thời gian | |
| C03 | 3 kênh trùng thời gian | Theo thứ tự Shopee, TikTok, website | |
| C04 | File lẫn lượt gửi hỏng | Ghi lỗi, đơn tốt vẫn chạy | V1 |
| C05 | File có ký tự BOM | Đọc được | |
| C06 | Một file hỏng hoặc sai cấu trúc | Không xử lý đơn nào | |
| C07 | File rỗng | Chạy bình thường | |

### 2.4. Nạp tồn đầu kỳ: `SeederTest` (5 test)

| Mã | Case | Kết quả mong đợi |
|---|---|---|
| D01 | Nạp file mẫu | 20 sản phẩm, 40 dòng tồn |
| D02 | Nạp lại khi tồn đã thay đổi | Giữ tồn hiện tại |
| D03 | Tạo tài khoản demo hai lần | Một tài khoản, mật khẩu được băm |
| D04 | Không cấu hình tài khoản demo | Không tạo tài khoản |
| D05 | Hai file CSV có BOM ở đầu | Cột `ma_sp` đọc đúng, đủ SP001 đến SP020 |

### 2.5. Toàn bộ dữ liệu mẫu: `SampleDataTest` (10 test)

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

Số mong đợi lấy từ một bản mô phỏng viết riêng, không phải đáp án của công ty.

### 2.6. Trang web và đăng nhập: `DashboardTest` (10 test)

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

## 3. Kiểm tra chạy song song (làm thủ công)

Unit test chạy trong một tiến trình nên phần này chạy riêng, không nằm trong `php artisan test`.

| Mã | Case | Kết quả | |
|---|---|---|---|
| G01 | 3 lệnh nạp dữ liệu mẫu cùng lúc | Tồn và số đơn giống hệt chạy một lần | Đạt |
| G02 | 4 tiến trình cùng gửi một đơn rồi cùng huỷ, lặp 30 lần | 30 đơn, trừ 30 lần, cộng lại 30 lần | Đạt |
| G03 | 4 tiến trình tranh 3 sản phẩm cuối | Đúng 3 đơn được nhận, tồn về 0 | Đạt |

## 4. Chưa kiểm tra

- Chạy trên Supabase và build `Dockerfile`.
- Giao diện trên trình duyệt chỉ xem thủ công, chưa có test tự động.
