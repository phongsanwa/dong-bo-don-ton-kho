# SRS: Đồng bộ đơn hàng và tồn kho đa kênh

## Đặc tả yêu cầu phần mềm, bản thu nhỏ

| Mục | Nội dung |
| :---- | :---- |
| Phiên bản | 1.9 |
| Ngày | 17/12/2026 |
| Trạng thái | Đã duyệt |
| Tác giả | Nguyễn Quốc Phong |
| Nguồn yêu cầu | Đề bài và data/DOC\_TRUOC.md |
| Tài liệu liên quan | Tài liệu thiết kế (DESIGN.md), kế hoạch test (unit-test.md), README |

Tài liệu này mô tả hệ thống phải làm gì. Cách hiện thực (cấu trúc bảng, khoá giao dịch, framework) nằm trong tài liệu thiết kế. Bộ số liệu kiểm tra cụ thể nằm trong kế hoạch test.

## Lịch sử thay đổi

| Phiên bản | Ngày | Nội dung |
| :---- | :---- | :---- |
| 1.0 | 16/12/2026 | Bản đầu tiên, viết sau khi hoàn thành bài để đối chiếu lại với mã nguồn. |
| 1.1 | 16/12/2026 | Tách yêu cầu khỏi thiết kế; thêm vòng đời đơn, yêu cầu giao tiếp, phân quyền, yêu cầu phi chức năng có mục tiêu, tiêu chí nghiệm thu dạng Cho trước/Khi/Thì, ưu tiên và cách kiểm chứng, phạm vi cho bản production, mục duyệt. Bỏ yêu cầu bài đăng Facebook. |
| 1.2 | 16/12/2026 | Sửa cho khớp hệ thống hiện tại: đủ 5 đơn bị từ chối có sự kiện huỷ hoặc hoàn; chốt AS-04 và cập nhật bảng chuyển trạng thái; viết lại FR-11, FR-12, FR-16, AC-06, AC-08; thêm AC-10; chuyển tồn trước và sau, lịch sử cảnh báo và nhật ký lượt nạp (NFR-07) sang phạm vi production; ghi rõ điều kiện đo của NFR-02; thêm cột hiển thị vào bảng trạng thái; ghi rõ hai chương trình đối chiếu; điền ma trận truy vết. |
| 1.3 | 16/12/2026 | Sửa câu chữ FR-06, FR-07, FR-08, AC-01, AC-02 cho khớp AS-04 và bảng chuyển trạng thái. Hành vi của hệ thống không đổi. |
| 1.4 | 16/12/2026 | Khôi phục dòng 1.0 và mô tả của 1.1 trong Lịch sử thay đổi; thêm AC-11, AC-12, AC-13 cho FR-05, FR-17, FR-18; ma trận truy vết thêm cột Tiêu chí nghiệm thu, dòng NFR-09 và lý do không có IF-02, IF-03, NFR-04, NFR-11; ghi rõ hai chương trình đối chiếu không mô phỏng AS-04. Hành vi của hệ thống không đổi. |
| 1.5 | 16/12/2026 | Cập nhật ma trận truy vết theo các test mới cho AC-01, AC-04, AC-08, AC-09, AC-10, AC-13 và dòng 6, 7, 8, 12 của Bảng chuyển trạng thái. Yêu cầu và hành vi của hệ thống không đổi. |
| 1.6 | 16/12/2026 | Ghi kết quả đo NFR-03 và thử NFR-08 trên Render vào ma trận truy vết. Yêu cầu và hành vi của hệ thống không đổi. |
| 1.7 | 16/12/2026 | Thêm trang Sự kiện bị bỏ qua: FR-19, AC-14; AC-12 áp dụng cho 6 trang dữ liệu. Quy tắc trừ và cộng tồn không đổi. |
| 1.8 | 16/12/2026 | FR-14: thêm lọc theo ngày đặt. FR-18: số đơn trong ô doanh thu liên kết tới trang đơn hàng. Thêm AC-15. Cách tính doanh thu không đổi. |
| 1.9 | 17/12/2026 | Đổi trạng thái thành Đã duyệt; tài liệu thiết kế là DESIGN.md. Yêu cầu và hành vi của hệ thống không đổi. |

# Mục đích và phạm vi

Một nhà bán hàng bán 20 mã sản phẩm trên 3 kênh (Shopee, TikTok Shop, Website) và xuất hàng từ 2 kho (Hà Nội, Hồ Chí Minh). Mỗi kênh gửi thông tin đơn theo cấu trúc riêng. Hệ thống gom đơn của cả 3 kênh về một mẫu chung, giữ tồn kho của từng mã tại từng kho luôn đúng, từ chối đơn không đủ hàng thay vì để tồn âm, cảnh báo mã sắp hết và cho nhân viên theo dõi qua trang web.

**Trong phạm vi bản này:** nạp danh mục và tồn đầu kỳ, nạp sự kiện đơn từ file JSON giả lập webhook, xử lý tồn theo quy tắc nghiệp vụ, cảnh báo tồn thấp, trang xem, đăng nhập, báo cáo doanh thu.

Các hạng mục cần có khi đưa vào vận hành thật nhưng chưa làm ở bản này được liệt kê ở mục Phạm vi cho bản production, kèm lý do để sau.

# Người dùng và phân quyền

| Vai trò | Nhu cầu | Quyền ở bản này | Quyền ở production |
| :---- | :---- | :---- | :---- |
| Quản trị | Nạp dữ liệu, xử lý sự cố | Một tài khoản dùng chung, xem và nạp tất cả | Toàn quyền, quản lý tài khoản |
| Nhân viên vận hành kho | Biết tồn từng mã tại từng kho, mã nào sắp hết | Như Quản trị | Xem tồn, cảnh báo |
| Nhân viên CSKH / sàn | Tra trạng thái đơn, biết đơn nào bị từ chối và vì sao | Như Quản trị | Xem đơn, đơn bị từ chối |
| Quản lý | Theo dõi doanh thu theo ngày, theo kênh | Như Quản trị | Xem báo cáo |

# Thuật ngữ

| Thuật ngữ | Nghĩa |
| :---- | :---- |
| Sự kiện (event) | Một lần kênh gửi thông tin đơn sang. Một đơn có thể có nhiều sự kiện: tạo, huỷ, hoàn, hoặc gửi trùng. |
| Khoá đơn | Cặp (kênh, mã đơn). Hai kênh có thể trùng mã đơn mà vẫn là hai đơn khác nhau. |
| Tồn | Số lượng của một mã tại một kho mà hệ thống ghi nhận còn bán được. |
| Tồn tối thiểu | Ngưỡng do nhà bán đặt cho từng mã tại từng kho; thấp hơn ngưỡng thì cần cảnh báo. |
| Bán vượt tồn (oversell) | Nhận đơn khi kho không còn đủ hàng. Hệ thống phải ngăn tình trạng này. |
| Tồn giữ chỗ, tồn an toàn | Khái niệm dùng khi đồng bộ tồn lên sàn; chưa dùng ở bản này (xem mục Phạm vi cho bản production). |
| Xử lý lặp an toàn (idempotent) | Nhận cùng một sự kiện nhiều lần cho ra kết quả như nhận một lần. |

# Dữ liệu đầu vào

| Nguồn | Nội dung |
| :---- | :---- |
| san\_pham.csv | 20 mã: mã, tên, giá bán. File có BOM UTF-8. |
| ton\_kho\_dau\_ky.csv | Tồn đầu kỳ và tồn tối thiểu theo mã × kho. File có BOM UTF-8. |
| don\_shopee.json, don\_tiktok.json, don\_web.json | Sự kiện đơn của từng kênh, mỗi kênh một cấu trúc. |

## Ánh xạ về mẫu chung

| Trường chuẩn | Shopee | TikTok | Web |
| :---- | :---- | :---- | :---- |
| Mã đơn | order\_sn | data.order\_id | ma\_don |
| Sự kiện tạo | READY\_TO\_SHIP | AWAITING\_SHIPMENT | moi |
| Sự kiện huỷ | CANCELLED | CANCELLED | huy |
| Sự kiện hoàn | TO\_RETURN | RETURN\_COMPLETED | hoan |
| Thời điểm | update\_time, Unix giây (UTC) | ISO 8601 có \+07:00 | dd/mm/yyyy HH:mm, không múi giờ |
| Kho | WH\_HN / WH\_HCM | Kho Hà Nội / Kho Hồ Chí Minh | HN / HCM |
| Mã sản phẩm | model\_sku | seller\_sku | ma |
| Số lượng | model\_quantity\_purchased | quantity | sl |
| Đơn giá thực bán | model\_discounted\_price (số) | sale\_price (chuỗi) | don\_gia |

# Vòng đời đơn hàng

Mỗi khoá đơn luôn ở đúng một trạng thái. Trạng thái chỉ đổi theo bảng chuyển trạng thái dưới đây; sự kiện không có trong bảng thì không làm đổi tồn. Trang đơn hàng dùng tên ngắn gọn hơn cho nhân viên, ghi ở cột cuối.

| Trạng thái | Ý nghĩa | Tồn đang bị giữ bởi đơn? | Hiển thị trên trang đơn hàng |
| :---- | :---- | :---- | :---- |
| Chưa có | Hệ thống chưa nhận sự kiện nào của khoá đơn này | Không | Không hiển thị |
| Đã trừ tồn | Đơn được chấp nhận, tồn đã giảm theo các dòng của đơn | Có | Đã nhận |
| Bị từ chối | Đơn thiếu tồn ở ít nhất một dòng, không dòng nào bị trừ | Không | Bị từ chối |
| Đã cộng lại | Đơn từng trừ tồn, sau đó bị huỷ hoặc hoàn, tồn đã được trả lại | Không | Đã huỷ (sự kiện huỷ) hoặc Đã hoàn (sự kiện hoàn) |
| Huỷ trước khi tạo | Nhận sự kiện huỷ hoặc hoàn trước sự kiện tạo; đơn chưa bao giờ trừ tồn (AS-04) | Không | Không hiển thị khi chưa có sự kiện tạo; sau đó là Đã huỷ hoặc Đã hoàn, theo sự kiện đến trước |

## Bảng chuyển trạng thái

| Trạng thái hiện tại | Sự kiện | Điều kiện | Trạng thái mới | Tác động lên tồn | Ghi nhận |
| :---- | :---- | :---- | :---- | :---- | :---- |
| Chưa có | Tạo | Đủ tồn mọi dòng | Đã trừ tồn | Trừ mọi dòng | Lịch sử tồn |
| Chưa có | Tạo | Thiếu ít nhất một dòng | Bị từ chối | Không đổi | Nhật ký từ chối |
| Chưa có | Huỷ / Hoàn |  | Huỷ trước khi tạo | Không đổi | Bỏ qua, có lý do |
| Đã trừ tồn | Tạo |  | Giữ nguyên | Không đổi | Bản trùng |
| Đã trừ tồn | Huỷ / Hoàn |  | Đã cộng lại | Cộng lại đúng số đã trừ | Lịch sử tồn |
| Bị từ chối | Tạo |  | Giữ nguyên | Không đổi | Bản trùng |
| Bị từ chối | Huỷ / Hoàn |  | Giữ nguyên | Không đổi | Bỏ qua, có lý do |
| Đã cộng lại | Tạo |  | Giữ nguyên | Không đổi | Bản trùng |
| Đã cộng lại | Huỷ / Hoàn |  | Giữ nguyên | Không đổi | Bỏ qua, có lý do |
| Huỷ trước khi tạo | Tạo lần đầu | Không xét tồn (AS-04) | Giữ nguyên; đơn bắt đầu hiển thị | Không đổi | Bỏ qua, có lý do |
| Huỷ trước khi tạo | Tạo các lần sau |  | Giữ nguyên | Không đổi | Bản trùng |
| Huỷ trước khi tạo | Huỷ / Hoàn |  | Giữ nguyên | Không đổi | Bỏ qua, có lý do |

# Yêu cầu chức năng

Ưu tiên: Must là bắt buộc của đề bài; Should là phần cộng điểm. Cách kiểm chứng: Test là test tự động; Tay là kiểm tra trên trang web.

## Nạp và chuẩn hoá dữ liệu

| Mã | Yêu cầu | Ưu tiên | Kiểm chứng |
| :---- | :---- | :---- | :---- |
| FR-01 | Nạp danh mục 20 sản phẩm và tồn đầu kỳ của 40 cặp (mã, kho), kể cả khi file có BOM. | Must | Test |
| FR-02 | Chuyển sự kiện của cả 3 kênh về mẫu chung theo bảng ánh xạ; thời điểm quy về một múi giờ thống nhất. | Must | Test |
| FR-03 | Xử lý sự kiện của cả 3 kênh theo thứ tự thời điểm; kết quả không phụ thuộc thứ tự nguồn được đọc. | Must | Test |
| FR-04 | Lưu lại mọi sự kiện đã nhận, kể cả bản trùng, ở dạng nguyên bản để truy vết. | Must | Test |
| FR-05 | Sự kiện có mã sản phẩm, kho hoặc trạng thái không nhận diện được bị đánh dấu không hợp lệ kèm lý do; các sự kiện khác vẫn được xử lý. | Must | Test |

## Xử lý đơn và tồn kho

| Mã | Yêu cầu | Ưu tiên | Kiểm chứng |
| :---- | :---- | :---- | :---- |
| FR-06 | Sự kiện tạo của khoá đơn đang ở trạng thái Chưa có: nếu kho xuất đủ tồn cho mọi dòng thì trừ tồn toàn bộ đơn. | Must | Test |
| FR-07 | Sự kiện tạo của khoá đơn đã từng nhận sự kiện tạo hợp lệ: không trừ thêm, ghi nhận là bản trùng. Sự kiện tạo đầu tiên của khoá đơn ở trạng thái Huỷ trước khi tạo không phải bản trùng: không trừ tồn, ghi lý do bỏ qua (AS-04). | Must | Test |
| FR-08 | Sự kiện tạo của khoá đơn đang ở trạng thái Chưa có mà thiếu tồn ở bất kỳ dòng nào thì bị từ chối nguyên đơn; nhật ký từ chối ghi mã, kho, số cần, số còn của từng dòng thiếu. | Must | Test |
| FR-09 | Huỷ hoặc hoàn đơn đang ở trạng thái Đã trừ tồn: cộng lại đúng số đã trừ vào đúng kho đã trừ. | Must | Test |
| FR-10 | Huỷ hoặc hoàn đơn ở mọi trạng thái khác: không cộng tồn, ghi lý do bỏ qua. | Must | Test |
| FR-11 | Mọi thay đổi tồn đều được ghi vào lịch sử tồn: mã, kho, số thay đổi (âm là trừ, dương là cộng), lý do (tồn đầu kỳ, đơn mới, huỷ, hoàn), đơn gây ra (trừ tồn đầu kỳ) và thời điểm ghi. | Must | Test |

## Cảnh báo

| Mã | Yêu cầu | Ưu tiên | Kiểm chứng |
| :---- | :---- | :---- | :---- |
| FR-12 | Hệ thống đưa ra danh sách mã đang dưới mức tối thiểu, tính từ tồn hiện tại. Mỗi cặp (mã, kho) có tối đa một dòng; tồn trở lại từ mức tối thiểu trở lên thì cặp đó không còn trong danh sách. | Must | Test |

## Trang web

| Mã | Yêu cầu | Ưu tiên | Kiểm chứng |
| :---- | :---- | :---- | :---- |
| FR-13 | Trang tồn kho: tồn hiện tại và tồn tối thiểu của 20 mã × 2 kho; làm nổi các dòng dưới mức tối thiểu. | Must | Tay, Test |
| FR-14 | Trang đơn hàng: kênh, mã đơn, kho, thời điểm (giờ Việt Nam), trạng thái; lọc theo kênh, trạng thái và ngày đặt (theo giờ Việt Nam). Các bộ lọc dùng kết hợp được và được giữ khi chuyển trang. | Must | Tay, Test |
| FR-15 | Trang đơn bị từ chối: thời điểm, kênh, mã đơn và lý do chi tiết của từng dòng thiếu. | Must | Tay, Test |
| FR-16 | Trang cảnh báo: danh sách mã đang dưới mức tối thiểu, gồm mã, tên sản phẩm, kho, tồn hiện tại, tồn tối thiểu và số còn thiếu. | Must | Tay, Test |
| FR-17 | Mọi trang yêu cầu đăng nhập; người chưa đăng nhập được chuyển về trang đăng nhập. | Should | Test |
| FR-18 | Báo cáo doanh thu theo ngày và theo kênh, theo định nghĩa ở AS-07. Số đơn trong mỗi ô là liên kết tới trang đơn hàng, lọc sẵn theo ngày và kênh của ô đó, chỉ gồm các đơn đang được tính doanh thu theo AS-07. | Should | Test |
| FR-19 | Trang sự kiện bị bỏ qua: số bản trùng, số sự kiện bỏ qua và danh sách từng sự kiện gồm thời điểm, mã đơn, kênh, loại sự kiện (tạo, huỷ, hoàn), kết quả và lý do. Nạp lại dữ liệu thì các sự kiện bị bỏ qua của lượt đó cũng được liệt kê. | Should | Tay, Test |

# Quy tắc nghiệp vụ

| Mã | Quy tắc |
| :---- | :---- |
| BR-01 | Tồn của một mã tại một kho không bao giờ âm, trong mọi tình huống, kể cả khi có lỗi. |
| BR-02 | Một khoá đơn trừ tồn tối đa một lần trong suốt vòng đời. |
| BR-03 | Một khoá đơn được cộng lại tồn tối đa một lần. |
| BR-04 | Tồn hiện tại luôn bằng tồn đầu kỳ cộng tổng các thay đổi đã ghi nhận. |
| BR-05 | Một sự kiện được xử lý trọn vẹn hoặc không có tác động: không có trạng thái trừ dở. |
| BR-06 | Nhiều sự kiện đến cùng lúc không được làm bán vượt tồn hay trừ trùng. |
| BR-07 | Nạp lại cùng bộ dữ liệu không làm thay đổi kết quả. |

# Yêu cầu giao tiếp

| Mã | Yêu cầu | Bản này | Production |
| :---- | :---- | :---- | :---- |
| IF-01 | Nhận sự kiện đơn của từng kênh. | Đọc từ file JSON | Endpoint webhook riêng cho từng kênh |
| IF-02 | Chỉ chấp nhận sự kiện thật sự do sàn gửi (xác thực chữ ký theo tài liệu của từng sàn). | Không áp dụng | Must |
| IF-03 | Phản hồi nhận sự kiện trong thời hạn sàn quy định, xử lý sau ở hàng đợi, để sàn không gửi lại vì quá hạn. | Không áp dụng | Must |
| IF-04 | Sàn gửi lại cùng một sự kiện nhiều lần thì kết quả không đổi (đã đảm bảo bởi BR-02, BR-03, BR-07). | Must | Must |
| IF-05 | Sự kiện cũ đến sau sự kiện mới hơn của cùng đơn không được làm lùi trạng thái. | Theo bảng chuyển trạng thái | Must, so sánh thêm thời điểm sự kiện |

# Yêu cầu phi chức năng

| Mã | Nhóm | Yêu cầu | Mục tiêu |
| :---- | :---- | :---- | :---- |
| NFR-01 | Thời gian | Thời điểm được lưu kèm múi giờ và hiển thị theo giờ Việt Nam (UTC+7). | Cả 3 kênh hiển thị đúng giờ gốc |
| NFR-02 | Hiệu năng | Nạp toàn bộ dữ liệu mẫu dưới 30 giây khi ứng dụng và cơ sở dữ liệu ở cùng máy hoặc cùng vùng (độ trễ mỗi lượt đi về dưới khoảng 4 ms). | Dưới 30 giây ở điều kiện này. Đo ngày 16/12/2026: 1,7–2,8 giây trên máy; khoảng 40 phút khi nạp từ Việt Nam lên Supabase châu Âu, do khoảng 31 lượt đi về mỗi sự kiện |
| NFR-03 | Hiệu năng | Thời gian tải mỗi trang khi ứng dụng đang chạy. | Dưới 3 giây |
| NFR-04 | Hiệu năng (production, đề xuất) | Thông lượng xử lý và độ trễ từ lúc sàn gửi đến lúc tồn cập nhật. | 50 sự kiện/giây; dưới 5 giây. Cần xác nhận với nghiệp vụ |
| NFR-05 | Độ tin cậy | Lỗi ở một sự kiện không dừng cả lượt xử lý. | 100% sự kiện hợp lệ còn lại được xử lý |
| NFR-06 | Bảo mật | Không lưu bí mật trong mã nguồn; mật khẩu người dùng được băm; truy cập qua HTTPS. | Không có bí mật trong lịch sử git |
| NFR-07 | Truy vết | Mỗi lượt nạp ghi lại người thực hiện, thời điểm, số sự kiện đã xử lý, bị từ chối, bị bỏ qua. | Chuyển sang Phạm vi cho bản production |
| NFR-08 | Vận hành | Ứng dụng không phụ thuộc ổ đĩa cục bộ của máy chủ; phiên đăng nhập không mất khi máy chủ khởi động lại. | Đúng trên Render free tier |
| NFR-09 | Vận hành | Lần truy cập đầu sau thời gian không dùng có thể chậm do gói hosting miễn phí; điều này được ghi rõ cho người dùng. | Có ghi chú trong README |
| NFR-10 | Kiểm thử | Test tự động chạy trên cơ sở dữ liệu riêng, không đụng dữ liệu đang chạy thật. | Bắt buộc |
| NFR-11 | Lưu trữ (đề xuất) | Thời gian giữ sự kiện gốc và lịch sử tồn. | Ít nhất 90 ngày. Cần xác nhận |

# Giao diện người dùng

Ứng dụng có 7 màn hình: đăng nhập, tồn kho, đơn hàng, đơn bị từ chối, sự kiện bị bỏ qua, cảnh báo, báo cáo doanh thu. Nội dung từng màn hình theo FR-13 đến FR-19. Bản này chưa có wireframe; giao diện tham chiếu là trang chạy thử.

# Giả định và quyết định

| Mã | Điểm đề bài không nói rõ | Quyết định |
| :---- | :---- | :---- |
| AS-01 | Giờ đơn Web không có múi giờ | Coi là giờ Việt Nam (+07:00). |
| AS-02 | Nhiều sự kiện trùng đúng thời điểm | Sắp theo thời điểm, rồi theo kênh, rồi theo thứ tự trong nguồn. Với dữ liệu mẫu, đổi thứ tự giữa các kênh không làm đổi kết quả. |
| AS-03 | Đơn bị từ chối, kênh gửi lại sự kiện tạo | Coi là bản trùng, không thử trừ lại. |
| AS-04 | Huỷ đến trước, sau đó sự kiện tạo mới tới | Đã chốt. Sự kiện huỷ hoặc hoàn đến trước được ghi vào nhật ký. Khi sự kiện tạo của cùng khoá đơn tới, kể cả ở lượt nạp sau, đơn giữ trạng thái Huỷ trước khi tạo và hiển thị là Đã huỷ hoặc Đã hoàn theo sự kiện đến trước; không trừ tồn, không tính là bị từ chối và không tính doanh thu. |
| AS-05 | Hàng hoàn có qua kiểm tra chất lượng không | Không; hàng hoàn được cộng thẳng vào tồn. |
| AS-06 | Kho trong sự kiện huỷ hoặc hoàn khác kho lúc tạo | Cộng lại vào kho đã trừ lúc tạo đơn. |
| AS-07 | Định nghĩa doanh thu | Tổng đơn giá thực bán × số lượng của các đơn đang ở trạng thái Đã trừ tồn, tính vào ngày tạo đơn theo giờ Việt Nam. Chưa gồm phí vận chuyển và phí sàn vì dữ liệu không có. Đơn bị huỷ hoặc hoàn sau đó bị loại khỏi ngày tạo đơn. |
| AS-08 | Hoàn một phần đơn | Dữ liệu chỉ có hoàn toàn bộ đơn. Bản này coi mọi sự kiện hoàn là hoàn toàn bộ. |

# Tiêu chí nghiệm thu

| Mã | Cho trước | Khi | Thì |
| :---- | :---- | :---- | :---- |
| AC-01 | Khoá đơn ở trạng thái Chưa có; kho có đủ tồn cho mọi dòng của đơn | Nhận sự kiện tạo | Tồn mỗi dòng giảm đúng số lượng; đơn ở trạng thái Đã trừ tồn |
| AC-02 | Khoá đơn ở trạng thái Chưa có; một dòng của đơn thiếu tồn | Nhận sự kiện tạo | Không dòng nào bị trừ; đơn Bị từ chối; nhật ký ghi đúng dòng thiếu |
| AC-03 | Đơn đã trừ tồn | Nhận lại sự kiện tạo của cùng khoá đơn | Tồn không đổi; sự kiện được ghi là bản trùng |
| AC-04 | Đơn đã trừ tồn | Nhận sự kiện huỷ hoặc hoàn | Tồn được cộng lại đúng số và đúng kho; đơn Đã cộng lại |
| AC-05 | Đơn bị từ chối hoặc đã cộng lại | Nhận sự kiện huỷ hoặc hoàn | Tồn không đổi |
| AC-06 | Tồn của một mã đang ở mức tối thiểu | Một đơn làm tồn xuống dưới mức đó | Cặp (mã, kho) có đúng một dòng trong danh sách mã đang dưới mức tối thiểu |
| AC-07 | Hai đơn cùng cần món hàng cuối cùng | Hai sự kiện được xử lý đồng thời | Chỉ một đơn được chấp nhận; tồn bằng 0, không âm |
| AC-08 | Đã nạp toàn bộ dữ liệu một lần | Nạp lại cùng dữ liệu | Tồn, trạng thái đơn và danh sách mã đang dưới mức tối thiểu không đổi |
| AC-09 | Sự kiện của 3 kênh với 3 định dạng thời gian | Hiển thị trên trang đơn hàng | Giờ hiển thị trùng giờ gốc theo giờ Việt Nam |
| AC-10 | Sự kiện huỷ hoặc hoàn của một khoá đơn đã đến trước | Nhận sự kiện tạo của khoá đơn đó | Tồn không đổi; đơn ở trạng thái Huỷ trước khi tạo, hiển thị là Đã huỷ hoặc Đã hoàn |
| AC-11 | Một lượt nạp có sự kiện mang mã sản phẩm, kho hoặc trạng thái lạ, lẫn với sự kiện hợp lệ | Nạp các sự kiện đó | Sự kiện lạ không làm đổi tồn, không tạo đơn, được ghi là không hợp lệ kèm lý do; các sự kiện hợp lệ vẫn được xử lý |
| AC-12 | Người dùng chưa đăng nhập | Mở bất kỳ trang nào trong 6 trang dữ liệu | Được chuyển về trang đăng nhập, không thấy dữ liệu |
| AC-13 | Một đơn đã trừ tồn, tạo ngày D, đang được tính vào doanh thu ngày D | Nhận sự kiện huỷ hoặc hoàn của đơn đó vào ngày khác | Doanh thu ngày D của kênh đó giảm đúng giá trị đơn; doanh thu ngày huỷ hoặc hoàn không đổi |
| AC-14 | Đã nạp dữ liệu mẫu một lần | Mở trang sự kiện bị bỏ qua | Có đúng 12 bản trùng và 5 sự kiện huỷ hoặc hoàn của đơn bị từ chối, mỗi dòng có lý do |
| AC-15 | Đã nạp dữ liệu mẫu | Bấm "9 đơn" ở ô 01/12/2026 – Shopee của báo cáo doanh thu | Trang đơn hàng hiện đúng 9 đơn; tổng tiền của chúng bằng 59.340.000 ₫, đúng bằng doanh thu của ô |

## Kết quả mong đợi trên dữ liệu mẫu

Kế hoạch test dùng bộ dữ liệu mẫu của đề bài với các kết quả mong đợi sau. Số liệu được tính bằng hai chương trình độc lập với mã nguồn của hệ thống và hai chương trình cho cùng kết quả.

Cả hai chương trình đều do AI viết, độc lập với nhau và không dùng code Laravel. Chương trình thứ nhất, verification/make\_expected.py, đã tạo ra tests/expected.json; chạy lại ngày 16/12/2026 cho ra file giống hệt. Chương trình thứ hai, verification/calc.py, chạy lại cùng ngày và khớp tests/expected.json ở tổng 250 sự kiện, 12 bản trùng, 40 dòng tồn cuối kỳ, 23 đơn bị từ chối (cả giờ, kho và số thiếu) và 4 mã đang dưới mức tối thiểu. calc.py không tính doanh thu.

Giới hạn: cả hai chương trình không mô phỏng AS-04. Khi sự kiện huỷ hoặc hoàn đến trước, chúng bỏ qua sự kiện đó mà không ghi nhớ, nên sự kiện tạo đến sau vẫn bị trừ tồn, khác với hệ thống. Kết quả vẫn khớp vì dữ liệu mẫu không có trường hợp này. AS-04 được kiểm chứng riêng bằng test tự động (xem IF-05 trong Ma trận truy vết).

| Chỉ số | Giá trị |
| :---- | :---- |
| Tổng sự kiện | 250 |
| Bản trùng bị bỏ qua | 12 |
| Đơn bị từ chối | 23, toàn bộ do SP005 và SP011 |
| Mã đang dưới mức tối thiểu | 4: SP005-HN, SP005-HCM, SP011-HN, SP011-HCM |
| Tồn cuối kỳ 40 dòng | Theo tests/expected.json |
| Huỷ hoặc hoàn đơn bị từ chối (không cộng tồn) | 5 đơn: WEB-0008, TikTok 5800000042 và 5800000061, Shopee 261200075SPX và 261200093SPX |
| Giờ hiển thị | Shopee 261200001SPX: 01/12/2026 09:00; WEB-0001: 01/12/2026 15:52; TikTok 5800000001: 01/12/2026 13:05 |

# Phạm vi cho bản production

Các hạng mục dưới đây cần có khi hệ thống chạy với sàn thật. Bản này chủ động chưa làm vì đề bài giới hạn trong dữ liệu giả lập và thời gian làm bài.

| Hạng mục | Vì sao cần | Vì sao để sau |
| :---- | :---- | :---- |
| Đồng bộ tồn ngược lên sàn | Khi 3 kênh cùng bán từ một kho, sàn phải biết tồn mới để ngừng nhận đơn; nếu không sẽ bán vượt tồn ngay trên sàn. | Cần API thật của sàn; đề bài loại ra |
| Tồn giữ chỗ và tồn an toàn theo kênh | Giữ hàng cho đơn chưa xác nhận và để dư một lượng cho từng kênh, giảm rủi ro bán vượt khi đồng bộ có độ trễ. | Phụ thuộc hạng mục đồng bộ tồn |
| Xác thực và hàng đợi webhook | Chặn sự kiện giả mạo; phản hồi kịp hạn để sàn không gửi lại; chịu được lúc đông đơn. | Bản này đọc từ file, không có endpoint công khai |
| Huỷ hoặc hoàn một phần đơn | Khách thường chỉ trả lại một phần đơn. | Dữ liệu mẫu không có trường hợp này |
| Phân bổ đơn nhiều kho | Khi một kho thiếu, có thể xuất từ kho khác thay vì từ chối đơn. | Đề bài quy định kho xuất cố định theo đơn |
| Kiểm định hàng hoàn | Hàng hoàn hỏng không được cộng lại vào tồn bán được. | Chưa có quy trình nghiệp vụ |
| Đối soát với sàn | Định kỳ so trạng thái đơn và tồn với dữ liệu trên sàn để phát hiện sự kiện bị lỡ. | Cần API thật của sàn |
| Giám sát và cảnh báo vận hành | Báo cho đội kỹ thuật khi webhook lỗi, hàng đợi tồn đọng hoặc tỉ lệ từ chối tăng bất thường. | Ngoài yêu cầu của đề bài |
| Tồn trước và sau trong lịch sử tồn | Đọc được ngay tồn tại từng thời điểm mà không phải cộng dồn các thay đổi. | Tồn tại từng thời điểm vẫn tính lại được từ tồn đầu kỳ và các thay đổi (BR-04) |
| Lịch sử mở và đóng cảnh báo | Biết mã xuống dưới mức tối thiểu từ lúc nào, đã được xử lý chưa. | Bản này chỉ cần biết mã nào đang thiếu |
| Nhật ký từng lượt nạp (NFR-07) | Mỗi lượt nạp ghi lại người thực hiện, thời điểm, số sự kiện đã xử lý, bị từ chối, bị bỏ qua. | Bản này nạp bằng lệnh, in số tổng ra màn hình và ghi nhật ký từng sự kiện |
| Đặt cơ sở dữ liệu cùng vùng với ứng dụng và người dùng (ví dụ Singapore) | Giảm độ trễ mỗi lượt đi về, vốn là nguyên nhân chính làm nạp chậm (NFR-02). | Bản chạy thử dùng cơ sở dữ liệu có sẵn ở châu Âu; nạp trên máy đã đạt yêu cầu |
| Xử lý sự kiện theo lô | Giảm số lượt đi về mỗi sự kiện (hiện khoảng 31), nạp nhanh cả khi cơ sở dữ liệu ở xa. | Phải viết lại phần trừ tồn và khoá; chưa cần với 250 sự kiện |
| Phân quyền theo vai trò | Mỗi vai trò chỉ thấy và làm được phần việc của mình. | Bản này chỉ có một tài khoản |

# Ma trận truy vết

Ma trận không có IF-02, IF-03 và NFR-04 vì chỉ áp dụng ở production, và không có NFR-11 vì còn là đề xuất chưa chốt. Dấu “—” nghĩa là chưa có tiêu chí nghiệm thu riêng; với yêu cầu phi chức năng, dùng cột Mục tiêu ở bảng Yêu cầu phi chức năng.

Trạng thái: đã đối chiếu với mã nguồn và bộ test ngày 16/12/2026. Tên lớp test nằm trong tests/Feature, riêng ChannelAdapterTest nằm trong tests/Unit. “Tay” là đã xem trên trình duyệt với bản chạy trên máy.

| Yêu cầu | Tiêu chí nghiệm thu | Thực hiện ở | Kiểm chứng bởi |
| :---- | :---- | :---- | :---- |
| FR-01 | — | InitialStockSeeder | SeederTest: test_products_and_opening_stock_are_loaded, test_bom_in_csv_files_does_not_break_the_first_column |
| FR-02 | AC-09 | ChannelAdapter, ShopeeAdapter, TiktokAdapter, WebsiteAdapter | ChannelAdapterTest: test_three_channels_become_the_same_event, test_cancel_and_return_statuses, test_tiktok_time_in_another_timezone_is_converted |
| FR-03 | — | ImportOrders::handle | ImportOrdersTest: test_earliest_order_across_channels_gets_the_last_unit, test_file_order_does_not_change_who_wins_a_tie; GoldenTest: test_order_of_the_three_files_does_not_matter |
| FR-04 | AC-03, AC-11 | OrderProcessor::log, bảng import_log | SampleDataTest: test_original_content_of_every_event_is_kept (cả 250 sự kiện); ImportOrdersTest: test_bad_entries_are_logged_and_the_rest_still_runs (sự kiện lỗi); OrderProcessorTest: test_every_delivery_is_logged |
| FR-05 | AC-11 | ChannelAdapter::build, OrderProcessor::logInvalid | ImportOrdersTest: test_unknown_sku_warehouse_and_status_are_logged_for_every_channel, test_bad_entries_are_logged_and_the_rest_still_runs |
| FR-06 | AC-01 | OrderProcessor::handleNew, moveStock | OrderProcessorTest: test_new_order_takes_stock_from_its_own_warehouse_only, test_order_can_take_the_last_unit, test_every_line_of_an_accepted_order_takes_its_own_quantity |
| FR-07 | AC-03, AC-10 | OrderProcessor::handleNew | OrderProcessorTest: test_duplicate_order_takes_stock_once, test_same_code_on_another_channel_is_another_order, test_event_that_keeps_the_state_is_logged_with_a_reason; SampleDataTest: test_orders_sent_twice_take_stock_once |
| FR-08 | AC-02 | OrderProcessor::handleNew, cột orders.shortages | OrderProcessorTest: test_order_is_rejected_whole_when_one_line_is_short, test_every_short_sku_is_listed |
| FR-09 | AC-04 | OrderProcessor::handleClose, moveStock | OrderProcessorTest: test_cancel_and_return_restock_exactly_once, test_restock_uses_what_was_taken_not_what_the_cancel_says, test_restock_goes_to_the_warehouse_the_stock_was_taken_from |
| FR-10 | AC-05 | OrderProcessor::handleClose | OrderProcessorTest: test_cancelling_a_rejected_order_does_not_restock, test_returning_a_rejected_order_does_not_restock, test_cancelling_an_unknown_order_does_not_restock, test_event_that_keeps_the_state_is_logged_with_a_reason; SampleDataTest: test_closing_rejected_orders_adds_nothing_back |
| FR-11 | — | OrderProcessor::moveStock, bảng stock_movements | OrderProcessorTest: test_ledger_records_each_change |
| FR-12 | AC-06 | View low_stock | OrderProcessorTest: test_alert_appears_below_minimum_per_warehouse, test_alert_disappears_after_restock; SampleDataTest: test_alerts |
| FR-13 | — | DashboardController::inventory, pages/inventory.blade.php | DashboardTest: test_pages_show_imported_data; Tay: phần làm nổi dòng thiếu |
| FR-14 | AC-09, AC-10, AC-15 | DashboardController::orders, pages/orders.blade.php | DashboardTest: test_orders_can_be_filtered_by_each_field, test_orders_can_be_filtered_by_vietnam_day, test_filters_are_kept_on_the_next_page, test_orders_are_split_into_pages; ImportOrdersTest: test_orders_page_shows_vietnam_time_for_every_channel, test_order_closed_before_creation_is_shown_as_cancelled_or_returned; Tay: đã xem trang |
| FR-15 | — | DashboardController::rejected, pages/rejected.blade.php | DashboardTest: test_rejected_page_lists_every_rejected_order_with_its_reason |
| FR-16 | — | DashboardController::alerts, pages/alerts.blade.php | DashboardTest: test_pages_show_imported_data; Tay: các cột của bảng |
| FR-17 | AC-12 | routes/web.php (middleware auth), LoginController | DashboardTest: test_guests_are_sent_to_login, test_login_and_logout |
| FR-18 | AC-13, AC-15 | View revenue_daily, DashboardController::revenue, pages/revenue.blade.php | DashboardTest: test_revenue_counts_only_active_orders_by_vietnam_day; ImportOrdersTest: test_revenue_uses_the_vietnam_day_and_only_active_orders, test_closing_an_order_later_lowers_revenue_of_the_day_it_was_placed; SampleDataTest: test_revenue_cell_links_to_exactly_the_orders_it_counts; GoldenTest: test_sample_data_gives_the_expected_result |
| FR-19 | AC-14 | DashboardController::skipped, pages/skipped.blade.php | DashboardTest: test_skipped_page_lists_duplicates_and_closings_that_did_not_restock; Tay: đã xem trang trên máy tính và cỡ điện thoại |
| BR-01 | AC-02, AC-07 | Khoá dòng tồn trong OrderProcessor::handleNew; ràng buộc inventory_qty_not_negative | GoldenTest: test_database_refuses_negative_stock, test_stock_matches_the_ledger_after_every_event |
| BR-02 | AC-03, AC-08 | OrderProcessor::handleNew; khoá duy nhất (channel, external_id) của bảng orders | OrderProcessorTest: test_duplicate_order_takes_stock_once, test_new_order_sent_again_after_cancel_does_not_take_stock, test_database_refuses_two_orders_with_the_same_code |
| BR-03 | AC-04, AC-05 | OrderProcessor::handleClose | OrderProcessorTest: test_cancel_and_return_restock_exactly_once, test_return_after_cancel_does_not_restock_again |
| BR-04 | — | OrderProcessor::moveStock, InitialStockSeeder | SampleDataTest: test_ledger_matches_stock; GoldenTest: test_stock_matches_the_ledger_after_every_event |
| BR-05 | AC-02 | DB::transaction trong OrderProcessor::process | OrderProcessorTest: test_failure_midway_rolls_everything_back |
| BR-06 | AC-07 | Khoá theo đơn (advisory lock) và khoá dòng tồn trong OrderProcessor | ConcurrencyTest: test_two_processes_with_the_same_order_take_stock_once, test_only_one_of_two_orders_gets_the_last_sp005 |
| BR-07 | AC-08 | OrderProcessor, InitialStockSeeder | GoldenTest: test_importing_twice_changes_nothing; ImportOrdersTest: test_importing_again_keeps_stock_every_status_and_the_low_stock_list; SeederTest: test_seeding_again_keeps_current_stock |
| IF-01 | — | Lệnh orders:import (ImportOrders) | ImportOrdersTest: test_file_list_must_contain_each_channel_once, test_one_unusable_file_stops_the_whole_import |
| IF-04 | AC-03, AC-05, AC-08 | OrderProcessor | Như BR-02, BR-03, BR-07 |
| IF-05 | AC-05, AC-10 | OrderProcessor::handleNew, handleClose | OrderProcessorTest: test_events_after_an_early_cancel_never_move_stock, test_new_order_sent_again_after_cancel_does_not_take_stock, test_event_that_keeps_the_state_is_logged_with_a_reason; ImportOrdersTest: test_order_returned_in_an_earlier_import_takes_no_stock, test_order_closed_before_creation_is_shown_as_cancelled_or_returned |
| NFR-01 | AC-09 | ChannelAdapter::TIMEZONE, cột timestamptz, config/app.php | ChannelAdapterTest: test_three_channels_become_the_same_event; ImportOrdersTest: test_orders_page_shows_vietnam_time_for_every_channel; đã đối chiếu 3 đơn mẫu ở bảng Kết quả mong đợi trong cơ sở dữ liệu |
| NFR-02 | — | ImportOrders | Đo tay ngày 16/12/2026: 1,7–2,8 giây với PostgreSQL trên cùng máy, đạt. Nạp từ Việt Nam lên Supabase châu Âu nằm ngoài điều kiện đo |
| NFR-03 | — | DashboardController, chỉ mục cơ sở dữ liệu | Đo tay ngày 16/12/2026 trên Render khi đang chạy, từ Việt Nam, DevTools tắt cache, mỗi trang một lần, thời gian Load: tồn kho 1,28 giây; đơn hàng 1,52; đơn bị từ chối 1,56; cảnh báo 1,45; doanh thu 2,04, đạt. Trang đăng nhập khoảng 1 giây. Trên máy: 5 trang dưới 1 giây. Trang sự kiện bị bỏ qua chưa đo trên Render |
| NFR-05 | AC-11 | ImportOrders::handle | ImportOrdersTest: test_bad_entries_are_logged_and_the_rest_still_runs. Chỉ áp dụng cho lỗi dữ liệu; lỗi cơ sở dữ liệu làm dừng lượt nạp, nạp lại thì an toàn theo BR-07 |
| NFR-06 | — | .gitignore, .env.example, model User, HTTPS của Render | SeederTest: test_demo_user_is_created_once_with_a_hashed_password; Tay: quét lịch sử git chỉ thấy giá trị mẫu trong .env.example; http tự chuyển sang https |
| NFR-07 | — | Chưa làm ở bản này | Không áp dụng; xem Phạm vi cho bản production |
| NFR-08 | — | config/session.php (phiên lưu trong cơ sở dữ liệu), Dockerfile | Đọc cấu hình; Tay ngày 16/12/2026 trên Render: khởi động lại service khi đang đăng nhập, tải lại trang tồn kho vẫn vào được, không phải đăng nhập lại, đạt |
| NFR-09 | — | README, phần mở đầu | Tay: README ghi máy chủ miễn phí ngủ khi không có người dùng, lần mở đầu có thể chờ khoảng một phút |
| NFR-10 | — | phpunit.xml (cơ sở dữ liệu dong_bo_test trên máy) | Đọc cấu hình; toàn bộ test chạy trên cơ sở dữ liệu này |

# Duyệt tài liệu

| Vai trò | Họ tên | Ngày | Ý kiến |
| :---- | :---- | :---- | :---- |
| Tác giả | Nguyễn Quốc Phong | 16/12/2026 |  |
| Người duyệt |  |  |  |

