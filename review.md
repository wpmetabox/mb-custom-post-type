# Review PR #123 (commit ed6d128)

**Kết luận:** Merge được.

Commit mới `ed6d128` đã bỏ `Helper::has_builder()` và đưa 3 chỗ về lại `defined( 'MBB_VER' )`. Diff so với master chỉ còn −7 dòng ở `src/ToggleStatusColumn.php`, giống quick fix trên forum.

Đã kiểm tra lại:
- Tái hiện bằng wp-cli trên AIO: thứ tự builder → cpt và cpt → builder đều có filter của CPT khi Builder apply.
- AIO tắt Builder: không lỗi.
- `php -l` và phpcs (`meta-box-aio/phpcs.xml`) pass.

Lưu ý khi merge: mô tả PR vẫn ghi nguyên nhân là `MBB_VER` không được define. Nên ghi đúng nguyên nhân (thứ tự `admin_init`) trong commit message khi squash.

Chưa kiểm tra: chưa test trên trình duyệt.
