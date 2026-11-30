# ShopNest — Design System: Bảng Hiệu

> Hướng thiết kế: **Bảng Hiệu** — signage / industrial catalog Việt Nam.
> Phiên bản: **Bảng Hiệu 2.0**, bổ sung lớp chrome kính (glass) sau pass navbar.
> Nền tảng: CSS thuần, token `--sn-*`, CSS Modules, React 19 + Inertia 3.
> Nguồn chuẩn kỹ thuật: `resources/css/`, `resources/js/components/ui/`, `COMPONENTS.md`, `AGENTS.md`.
> QA gần nhất: `docs/ui/PHASE-12-QA.md`.

## 1. Định vị

Bảng Hiệu lấy cảm hứng từ biển hiệu cửa hàng, catalogue in và tem nhãn công nghiệp: chữ đậm, đường kẻ rõ, màu cam đất làm tín hiệu, nền giấy lạnh ở light mode và nền than ở dark mode. Giao diện phải đọc nhanh, không trang trí thừa, không giả lập dashboard SaaS.

Ba nguyên tắc:

1. **Tín hiệu, không trang trí.** Accent chỉ dùng cho hành động chính, trạng thái đang chọn và liên kết quan trọng.
2. **Cấu trúc bằng đường kẻ, khoảng trắng và một lớp kính.** Glass là vật liệu của chrome nổi (dock, menu, sheet, panel), không phải hiệu ứng cho card nội dung; mỗi vùng chỉ một lớp blur và mọi bề mặt kính phải có fallback đặc.
3. **Dữ liệu thật.** Không bịa số liệu, badge, tab, cột hay filter. Thiếu dữ liệu thì bỏ UI, không tạo placeholder giả.

## 2. Typography

- **Font duy nhất:** Be Vietnam Pro, self-host qua `resources/css/fonts.css`. Không link Google Fonts ở production (`@font-face` woff2).
- **Numeric:** `--sn-font-numeric` = cùng font; số dùng `font-variant-numeric: tabular-nums` khi cần căn cột.
- **Weight:** 400 regular, 500 medium, 600 semibold, 700 bold.
- **Scale:** `2xs` 11px · `xs` 12px · `sm` 13px · `base` 15px · `md` 16px · `lg` 18px · `xl` 22px · `2xl` 28px · `3xl` 36px · `4xl` clamp(44–56px) · `display` clamp(48–76px).
- **Line height:** tight 1.08 cho display; snug 1.22 cho heading; normal 1.5 cho body; relaxed 1.65 cho prose.
- **Tracking:** tight -0.02em cho display; wide 0.06em cho eyebrow; wider 0.1em cho nhãn nhỏ.
- **Measure:** prose 65ch, lead 46ch.
- **Quy tắc:** mỗi viewport có 1 H1; heading dùng `Heading`; body dùng `Text`; eyebrow chỉ cho metadata thật, không rải trên mọi section.

## 3. Color

### 3.1 Hai tầng token

- `resources/css/tokens/primitive.css` — palette gốc, **file duy nhất được chứa hex**.
- `resources/css/tokens/semantic.css` — role token; component **chỉ dùng tầng này**.

Không dùng `var(--sn-neutral-*)`, `var(--sn-graphite-*)`, `var(--sn-accent-*)` trong component. `check:css` chặn hex/rgb/hsl ngoài `tokens/`.

### 3.2 Role token

| Nhóm | Token |
|---|---|
| Surface | `--sn-color-canvas`, `--sn-color-canvas-alt`, `--sn-color-surface`, `--sn-color-surface-sunken`, `--sn-color-surface-strong`, `--sn-color-surface-inverse` |
| Text | `--sn-color-text`, `--sn-color-text-muted`, `--sn-color-text-faint`, `--sn-color-text-inverse`, `--sn-color-text-on-strong` |
| Line | `--sn-color-border`, `--sn-color-border-strong`, `--sn-color-border-inverse` |
| Accent | `--sn-color-accent`, `--sn-color-accent-hover`, `--sn-color-accent-text`, `--sn-color-accent-wash`, `--sn-color-on-accent`, `--sn-color-focus` |
| Success | `--sn-color-success`, `--sn-color-success-text`, `--sn-color-success-wash`, `--sn-color-on-success` |
| Warning | `--sn-color-warning`, `--sn-color-warning-text`, `--sn-color-warning-wash`, `--sn-color-on-warning` |
| Danger | `--sn-color-danger`, `--sn-color-danger-text`, `--sn-color-danger-wash`, `--sn-color-on-danger` |
| Neutral badge | `--sn-color-neutral`, `--sn-color-neutral-text`, `--sn-color-neutral-wash` |
| Utility | `--sn-color-overlay`, `--sn-color-selection`, `--sn-color-scrim` |
| Glass chrome | `--sn-color-canvas-deep`, `--sn-glass-tint`, `--sn-glass-control`, `--sn-glass-control-hover`, `--sn-glass-field`, `--sn-glass-menu`, `--sn-glass-hover`, `--sn-glass-press`, `--sn-glass-hairline`, `--sn-glass-highlight`, `--sn-glass-ring`, `--sn-shadow-glass`, `--sn-shadow-float`, `--sn-shadow-accent` |

### 3.3 Light / dark

- Light: giấy lạnh (`neutral-100/50/0`), chữ than (`neutral-950`), accent cam đất `accent-600`.
- Dark: than (`graphite-950/900/850`), chữ sáng (`graphite-50/200/300`), accent sáng hơn (`--sn-signal-accent`).
- Selector duy nhất: `[data-theme='dark']`. Không còn `.dark`.
- `color-scheme` được set bằng JS (`useTheme`) và trong token.
- Fallback không JS: `@media (prefers-color-scheme: dark)` chỉ áp cho `:root:not([data-theme])`.
- Wash/border dark được chỉnh riêng, không đảo màu máy móc.

### 3.4 Quy tắc dùng màu

- Accent: CTA chính, tab active, focus ring, link quan trọng. Không dùng accent cho toàn bộ heading.
- Success/warning/danger chỉ cho trạng thái thật, không dùng trang trí.
- Nền tối đa 2 tầng trong một vùng (canvas → surface). Không card lồng card.
- Chart: dùng token (`var(--sn-color-accent)`…), grid 1px, không gradient, không glow.

### 3.5 Brand lockup

- Mark dùng `BrandMark` (`components/layout/BrandMark.tsx`): PNG `ShopnestLogo.png` làm alpha mask, tô `--sn-color-accent`, nên mark tự sáng đúng ở dark mode.
- Wordmark `.sn-brand__name`: `--sn-color-accent`, weight 600, tracking snug. Mark và wordmark dùng cùng một màu brand.
- Wordmark là brand, không phải control: accent ở đây là brand color, không phá quy tắc accent dành cho hành động.
- Hover/focus của link brand chuyển wordmark sang `--sn-color-accent-hover`.
- Mark là decorative (`aria-hidden`); accessible name lấy từ wordmark, không lặp `alt`.
- Workspace sidebar dùng lại đúng lockup của navbar: `BrandMark` + `.sn-brand__name` accent, weight 600; role label nằm dưới wordmark với màu muted. Không dùng `<img>` logo gốc hay wordmark đen riêng.

## 4. Space & layout

- Cơ số 4px: `--sn-space-1..32`.
- Container: `--sn-container` 90rem, narrow 65rem, form 26.25rem / wide 37.5rem.
- Section rhythm: `--sn-section` clamp(40–72px), tight clamp(24–40px).
- Shell: header 56px (workspace), topbar 56px, sidebar 232px, account rail 220px, filter rail 264px. Workspace chrome inset 12px (`--sn-shell-inset`) và cách nhau 12px (`--sn-shell-gap`).
- Storefront dock: slab kính 60px + inset 10px, tổng `--sn-header-stuck` 80px. Mọi sticky offset trong storefront dùng `calc(var(--sn-header-stuck) + var(--sn-space-2))`, không dùng `--sn-header`.
- Glass: ranh giới sử dụng, token, tầng và lộ trình rollout ở mục 6.
- Breakpoint dùng trong CSS: 640 / 768 / 1024 / 1280. QA chạy 375/390/480/768/1024/1280/1440.
- Workspace: sidebar và topbar là hai slab kính nổi, inset 12px, bo `--sn-radius-2xl`, nền trang `--sn-color-canvas-deep`; `.sn-workspace__content` offset `calc(var(--sn-sidebar) + var(--sn-shell-inset))`; `.sn-workspace__main` padding 20/24; <768 sidebar off-canvas + overlay + toggle.
- Storefront: header + `main` + footer; ChatDock mount một lần trong `StorefrontLayout`.
- Account: `StorefrontLayout` + rail; không mount chat lần hai.
- Auth: split/centered, brand panel riêng.

## 5. Shape & elevation

- Radius: none 0 · xs 2px · sm 4px · md 6px · lg 8px · xl 12px · 2xl 20px · 3xl 28px · pill. Control thêm `--sn-radius-control` 12; media card thêm `--sn-radius-card` 16 và `--sn-radius-media` 10; overlay thêm `--sn-radius-menu` 16 (panel) và `--sn-radius-item` 10 (item).
- Card nội dung dùng `md/lg`; hero/panel lớn tối đa `xl` 12px. Media card dùng `--sn-radius-card` 16, ảnh bên trong `--sn-radius-media` 10. Chỉ chrome nổi được dùng `2xl` 20px (slab kính) và `3xl` 28px (sheet).
- Quy tắc shape của hệ glass: **slab 20px, menu 16px, media card 16px (ảnh 10px), stat card frosted 16px, control 12px trên nội dung và pill trên chrome, media 12px**. Không trộn radius khác trong cùng một cụm.
- Menu dùng `--sn-radius-menu` 16 cho panel và `--sn-radius-item` 10 cho từng item. Menu kính chỉ dành cho chrome nổi (`sn-dropdown--glass`), menu trong workspace giữ nền đặc.
- Overlay dùng shape riêng: dialog `--sn-radius-menu` 16, sheet `--sn-radius-3xl` 28 và nổi cách viewport 12px, tooltip `--sn-radius-item` 10. Filter rail là content panel bo `--sn-radius-xl` 12 và cuộn trong, không dùng glass.
- Shadow chỉ cho lớp nổi: `--sn-shadow-popover`, `--sn-shadow-overlay` (popover/overlay), `--sn-shadow-glass` (dock kính), `--sn-shadow-float` (control nổi trong kính), `--sn-shadow-accent` (CTA accent). Không shadow cho card tĩnh.
- Bề mặt kính: đúng một lớp blur trên slab, không blur control con; chi tiết vật liệu, fallback và tầng ở mục 6.
- Border 1px `--sn-color-border`; border mạnh cho hover/selected.
- Chip dữ liệu (giảm giá, rating compact) dùng pill 20–24px cao, padding ngang 8, hairline + `--sn-glass-control` (rating) hoặc accent-wash (giảm giá). Tối đa hai chip metadata trên một product card; tag trạng thái vẫn tối đa hai.

## 6. Glass system

Glass là vật liệu của **lớp chrome nổi**, không phải hiệu ứng trang trí cho nội dung. Mục tiêu: dock, menu, sheet và panel đọc như cùng một vật liệu; card, bảng và form vẫn đặc để đọc lâu.

### 6.1 Ranh giới dùng

| Dùng glass | Giữ bề mặt đặc |
|---|---|
| Storefront dock, sticky toolbar | Table, data grid, form, multi-step dialog |
| Dropdown/context menu ngắn | Page section, hero band, footer band |
| Sheet mobile, chat panel, command palette | Field, input, select, textarea |
| Floating filter bar, floating action, toast | Content card không phải media |
| Workspace sidebar, topbar, filter bar | Chart card, data table, form dài |

**Frosted media card**: product card và category card dùng `--sn-glass-control` + `--sn-glass-hairline` + inset highlight + `--sn-shadow-card`, **không blur**. Control nằm trên ảnh (wishlist, quick action) dùng `surface="overlay"` với `--sn-glass-menu` để giữ tương phản trên mọi ảnh.

**Frosted stat card**: Insights, AnalyticsCard và metric card của workspace dùng cùng recipe frosted (glass-control, hairline, inset highlight, `--sn-shadow-card`, radius 16), **không blur**; chỉ filter bar và shell mới dùng slab blur.

**Overlay**: dialog giữ surface đặc (form/modal dài), bo 16. Sheet là slab kính nổi inset 12px, bo 28, nền `--sn-glass-menu` + blur; shell khoá header/footer, chỉ `sn-sheet__body` cuộn. Tooltip là overlay alpha `--sn-glass-menu` + hairline + highlight, bo 10, **không blur**. Filter rail là content panel đặc, bo 12, header/footer đứng yên và body cuộn trong.

**Hero stage (trang chủ)**: hero có thể dùng ảnh shop full-bleed đã blur + wash `--sn-color-canvas` làm nền, nhưng chỉ một lớp blur trên ảnh nền. Panel chữ dùng `--sn-glass-menu` + hairline + inset highlight + `--sn-shadow-glass`, **không thêm `backdrop-filter`** vì nền đã blur; tắt wash và dùng surface đặc khi `prefers-reduced-transparency`, ẩn wash trong `forced-colors`. Ngoại lệ này chỉ áp cho hero trang chủ, không dùng cho card nội dung hay section khác.

Ba luật cứng:

- Một vùng chỉ một lớp blur. Control nằm trong slab dùng `--sn-glass-field` (alpha, không blur).
- Không lồng slab trong slab. Tối đa ba tầng: `canvas-deep → glass slab → field`.
- Bề mặt chứa form dài hoặc nội dung cuộn dài dùng `--sn-color-surface`, không dùng glass.

### 6.2 Token

| Token | Vai trò | Light / dark |
|---|---|---|
| `--sn-color-canvas-deep` | Nền trang storefront và workspace, lùi một bậc để slab nổi | neutral-150 / graphite-950 |
| `--sn-glass-tint` | Nền slab chrome | trắng 0.78 / graphite 0.62 |
| `--sn-glass-control` | Nền button content (secondary/outline) | trắng 0.62 / trắng 0.06 |
| `--sn-glass-control-hover` | Hover của button content | trắng 0.9 / trắng 0.1 |
| `--sn-glass-field` | Nền control nằm trong slab | surface / trắng 0.07 |
| `--sn-glass-menu` | Nền menu, đục hơn slab | trắng 0.92 / graphite 0.88 |
| `--sn-glass-hover` / `--sn-glass-press` | Wash hover/press trên slab | ink 0.06 / 0.10 · trắng 0.07 / 0.11 |
| `--sn-glass-hairline` | Viền 1px | ink 0.10 / trắng 0.12 |
| `--sn-glass-highlight` | Inset highlight cạnh trên | trắng 0.90 / trắng 0.08 |
| `--sn-glass-ring` | Ring quanh badge/avatar nổi trên slab | trắng 0.92 / graphite 0.95 |
| `--sn-blur-glass` | Blur và saturate của slab (`scale.css`) | blur(22px) saturate(170%) |
| `--sn-shadow-glass`, `--sn-shadow-float`, `--sn-shadow-accent` | Shadow slab, control nổi, CTA accent (`semantic.css`) | theo theme |
| `--sn-shadow-card` | Shadow rest của media card (`semantic.css`) | rất mềm, nhuộm nền |
| `--sn-workspace-wash-warm` / `--sn-workspace-wash-cool` | Quầng material phía sau chrome workspace (`semantic.css`) | accent 0.07 + ink 0.035 / accent 0.06 + trắng 0.03 |
| `--sn-workspace-wash` | Tổ hợp hai radial-gradient của workspace | dùng `background` trên pseudo fixed |

Dark: kính phải sáng hơn canvas, không bao giờ tối hơn. Light: kính trắng trên giấy lạnh, không dùng trắng 100%.

**Workspace ambient wash**: chrome workspace không có ảnh cuộn phía sau như storefront dock, nên `.sn-workspace::before` giữ một lớp `position: fixed`, `z-index: -1`, nền `--sn-workspace-wash`, `pointer-events: none`. Đây là lớp material duy nhất cho glass workspace: alpha thấp, không blur filter, không animate, tắt trong `forced-colors`. Không dùng lớp này cho nội dung, card hay storefront.

### 6.3 Recipe

Recipe chuẩn của slab nằm ở `components/glass.css` dưới class `.sn-glass-surface` (workspace sidebar/topbar, filter bar). Menu kính vẫn giữ recipe cục bộ `.sn-dropdown--glass`; sheet giữ recipe cục bộ `.sn-sheet` trong `overlay.css`; dock vẫn dùng `.sn-storefront__card` cho tới Phase 9.

```css
.sn-glass-surface {
    border: 1px solid var(--sn-glass-hairline);
    border-radius: var(--sn-radius-2xl);
    background: var(--sn-glass-tint);
    box-shadow: var(--sn-shadow-glass);
    backdrop-filter: var(--sn-blur-glass);
    -webkit-backdrop-filter: var(--sn-blur-glass);
}

.sn-glass-surface--menu {
    border-radius: var(--sn-radius-menu);
    background: var(--sn-glass-menu);
    box-shadow: inset 0 1px 0 var(--sn-glass-highlight), var(--sn-shadow-overlay);
}
```

Mọi bề mặt kính phải kèm ba fallback, tất cả đặt nền đặc và tắt blur:

```css
@supports not ((backdrop-filter: blur(1px)) or (-webkit-backdrop-filter: blur(1px))) {
    .sn-glass-surface { background: var(--sn-color-surface); }
}

@media (prefers-reduced-transparency: reduce) {
    .sn-glass-surface {
        background: var(--sn-color-surface);
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
    }
}

@media (forced-colors: active) {
    .sn-glass-surface {
        border-color: CanvasText;
        background: Canvas;
        backdrop-filter: none;
        -webkit-backdrop-filter: none;
    }
}
```

### 6.4 Tầng và tương phản

- `canvas-deep → slab → field` là tối đa; không thêm tầng kính thứ tư.
- Nav, label và menu item trên slab dùng `--sn-color-text`; không dùng `text-faint` cho nội dung cần đọc.
- Khi slab nằm trên ảnh tối, tăng tint lên 0.86 hoặc dùng `--sn-glass-menu` để giữ AA.
- Accent trên kính chỉ cho CTA, selected và focus ring.

### 6.5 Trạng thái

- Hover: `--sn-glass-hover`, không đổi blur hay shadow lớn.
- Press: `--sn-glass-press` + `scale(.96)` hoặc dịch 1px.
- Open/selected: `--sn-glass-press` + hairline, hoặc accent-wash + accent-text.
- Focus: ring 2px `--sn-color-focus` offset 2; item trong menu dùng inset -2.
- Chỉ animate màu, opacity, transform; không animate `backdrop-filter`.

### 6.6 Hiệu năng và fallback

- Một `backdrop-filter` cho mỗi vùng; không đặt trên container cuộn dài.
- Không `will-change` cho slab; không filter trên control con.
- Luôn có fallback đặc; máy yếu thì giữ tint và bỏ blur, không hy sinh tương phản.
- Kiểm tra 375px và một máy Android tầm trung trước khi nhân rộng.

### 6.7 Rollout

| Phase | Phạm vi | Trạng thái |
|---|---|---|
| 1 | Storefront dock, BrandMark, dropdown locale/account | Xong |
| 2 | Button, input, field toàn cục | Xong |
| 3 | Product card: frosted media card + quick-action pill | Xong |
| 4 | Category card, Price/Rating chip | Xong |
| 5 | Sheet, dialog, tooltip, filter rail | Xong |
| 6 | Chat dock, panel, composer | Xong |
| 7 | Footer, newsletter, legal | Xong |
| 8 | Workspace sidebar, topbar, ambient wash, filter bar, stat card frosted | Xong |
| 9 | Data table, QA sweep toàn UI | Tiếp theo |
| 10 | Ví trả trước: sổ cái + phiếu nạp, admin duyệt nạp | Xong |
| 11 | Toast toàn cục: flash listener, glass menu, progress/pause | Xong |
| 12 | Chat 1-1 customer/seller: dock hai tab, inbox seller, read marker, tìm theo vai trò | Xong |
| 13 | Chat 1-1: sổ đối thoại trong dock, list phẳng, composer đặc | Xong |
| 14 | Khuyến mãi: band Flash Sale + promotion ledger, trang chi tiết | Xong |
| 15 | Auth: form board, brand panel, utility glass pill | Xong |

- Phase 2 đã hấp thụ override navbar (search pill, icon bubble, login pill) vào `button.css` và `field.css`; layout chỉ còn kích thước và trạng thái mở menu.
- Phase 6: chat dùng một slab kính cho dock (header/footer chrome), message list giữ nền đặc để đọc; composer và quick reply là field alpha, không blur.
- Phase 11: toast dùng glass-menu không blur, top-right dưới header, stack tối đa 3, pause + progress; flash backend là nguồn cho mutation qua Inertia, luồng axios/fetch giữ toast thủ công, không toast lỗi validate và không toast polling.
- Phase 12: chat 1-1 dùng dock kính hai tab Tin nhắn/Trợ lý ở storefront, nội dung thread và composer bề mặt đặc; seller có inbox riêng trong workspace, không bubble nổi. Badge chưa đọc đọc từ mốc `last_read_at` của từng phía; tìm người chat giới hạn customer thấy seller đang hoạt động, seller thấy customer đã có hội thoại hoặc đã mua.
- Phase 4: category tile dùng cùng recipe frosted với media card, ảnh 1:1 inset 8px bo `--sn-radius-media`, hover nhấc 3px + zoom 1.03, focus chỉ đổi border để ring không fade. Rating chip chỉ dùng ở ProductCard và BuyBox; Price discount chip là pill accent-wash.
- Phase 5: sheet kính nổi inset 12px bo 28, body cuộn riêng; dialog surface đặc bo 16, close 32px hit 44; tooltip overlay 10 không blur; filter rail đặc bo 12, header/footer cố định, body cuộn và clear all luôn tới được.
- Trang chủ customer đã redesign full composition: hero “storefront window”, flash sale thành band, suggestions thành rail, brand/editorial/trust bỏ card; mobile shelf 2 cột. Chi tiết ở 6.8.
- Phase 7: footer là content band đặc, masthead brand 5/7 + newsletter, directory 3 cột, bottom bar; bỏ social placeholder; newsletter có label Email.
- Layout chỉ được override kích thước, vị trí và radius cục bộ; không override tint, blur hay hairline của primitive.

Checklist cho mỗi component:

1. Phân loại chrome nổi hay nội dung.
2. Chọn radius theo mục 5.
3. Chỉ dùng token `--sn-glass-*`; không thêm alpha mới.
4. Đủ state: default, hover, focus-visible, active, disabled, loading, error, success (nếu có).
5. Đủ ba fallback.
6. Ảnh 375/768/1440, light/dark, zoom 200%, reduced motion.
7. Cập nhật bảng Rollout.

Definition of done cho toàn UI:

- Mọi chrome nổi dùng đúng năm dấu hiệu: tint, blur, hairline, inset highlight, shadow nhuộm màu nền.
- Không card nội dung nào có blur.
- `check:css` pass, không hex/alpha ngoài `tokens/`.
- Không còn menu hay panel nổi nào giữ radius 6 cũ.

### 6.8 Trang chủ

- Hero **storefront wash**: ảnh shop full-bleed `/images/shops/fashionhub.jpg` blur + wash canvas; panel chữ kính 5/12, media 7/12 giữ ảnh dẫn 4:5 + hai ảnh 4:3. Panel dùng `--sn-glass-menu`, radius 20, hairline, inset highlight, shadow-glass, không `backdrop-filter`. Animation: nền scale 1.16 → 1.08 trong 20s, panel/ảnh rise 320ms với stagger 80/160/220/280ms; reduced motion tắt hoàn toàn.
- Category shelf giữ 6 frosted tile, bỏ eyebrow; flash sale là band có rule accent 2px trên và hairline dưới, không card; best sellers grid 4/2; suggestions rail ngang card 16rem/13rem; brand split ảnh trái 7 cột, copy 5 cột, không card; editorial 5/3/4; trust ledger 4/2/1 cột với hairline dọc.
- Mobile: best sellers và flash sale 2 cột; rail card 13rem; trust 1 cột dưới 640.
- Home renders ngay từ Inertia props, không skeleton chặn first paint; `Home.module.css` đã xóa.

### 6.9 Footer

- Footer là content band đặc, nền `--sn-color-canvas-alt`, rule accent 2px trên cùng; **không dùng glass**.
- Masthead 5/7 ở desktop: brand lockup lớn + câu giới thiệu + contact bên trái; newsletter bên phải với hairline dọc. Mobile stack; compact footer ẩn newsletter và masthead còn 1 cột.
- Directory 3 cột từ 640px, 1 cột mobile; mỗi cột có top hairline, link 13px muted, hover accent + underline, focus-visible ring.
- Newsletter dùng label “Email” nhìn thấy, input + button cùng hàng từ 640px; mobile stack. Submit giữ toast hiện tại.
- Bottom bar: copyright, legal links và PaymentMarks; mobile stack. Social placeholder `href="#"` đã bỏ.

### 6.10 Trang chi tiết sản phẩm

- PDP là **product record**, không dùng tab: top stage rồi `Details`, `Reviews`, `Related products` xếp dọc, mỗi section có top hairline và `scroll-margin-top: calc(var(--sn-header-stuck) + 16px)`.
- Top stage desktop 6/6, một hairline dọc ở giữa `topGrid` (pseudo-element, không border trên cột) chạy hết chiều cao stage. Mobile thứ tự `intro` (seller, H1, rating, sold), `gallery`, `purchase`.
- Gallery là frosted media card: `--sn-glass-control` + hairline + inset highlight + `--sn-shadow-card`, bo `--sn-radius-card` 16, ảnh inset 8 bo `--sn-radius-media` 10, tỷ lệ 4:5. Thumb strip cuộn ngang hiển thị toàn bộ ảnh; counter overlay góc dưới trái; prev/next overlay từ 768px; ArrowLeft/ArrowRight trên khung ảnh; wishlist dùng `surface="overlay"`.
- Cột mua borderless: seller line compact (`ShopIdentity`), H1 28/36px, rating chip link tới `#reviews`, sold count; price line có stock text (success, danger khi hết), variants, quantity, hai CTA 2 cột từ 640px, delivery và assurance ledger 3 dòng. Không lồng panel giá hay panel giao hàng, không lặp shop card ở aside.
- Sticky cột mua chỉ từ 1024px và viewport cao ≥820px, offset `calc(var(--sn-header-stuck) + var(--sn-space-2))`; dưới ngưỡng đó cột chảy bình thường để CTA không bị cắt.
- `Details`: mô tả 7 cột + thông số 5 cột ở desktop, 1 cột mobile. Thông số lấy category, brand, SKU và thuộc tính của biến thể đang chọn, không liệt kê toàn bộ giá trị biến thể.
- `Reviews`: summary 4 cột (score, stars, breakdown tĩnh) + danh sách 8 cột; ngày dùng `created_at_human`; pager chỉ hiện khi `last_page > 1`, gọi `router.get` với `only: ['reviews']`, giữ scroll và cuộn về `#reviews`. Không render button filter khi không có `onFilter`.
- `Related products`: render `relatedProducts` thật từ controller, `ProductCard` 4 cột desktop / 2 cột mobile, action `Xem tất cả` trỏ category search; ẩn section khi rỗng. Không bịa badge, rating hay giá.
- Variant không khả dụng bị disable theo variant thật; biến thể hết hàng vẫn chọn được để stock và giá hiển thị đúng. Sản phẩm không có biến thể hoặc hết hàng khoá CTA.
- Không dùng glass cho section nội dung; chỉ gallery media card dùng recipe frosted, không blur. Ảnh 375/768/1440, light/dark, zoom 200%, reduced motion phải qua.

### 6.11 Trang thanh toán

- Checkout là **app screen**, không hero, không section rhythm marketing; nền tảng là form + order slip. Toàn bộ nội dung, route, field, handler và dữ liệu đơn giữ nguyên.
- Header: breadcrumb, H1, count badge, mô tả ngắn; **không eyebrow**, không label in hoa. Count badge giữ một pill duy nhất.
- Stepper là rail 3 cột đều, marker tròn + label, active đậm và accent, không dấu `/`, không thanh accent rời; mobile thu label về `--sn-text-xs`, vẫn một hàng.
- Desktop 7/5: form bên trái, order slip bên phải. Form dùng hairline section, address và payment là radio card, shipping là ledger row phẳng không card, note là field. Payment marks nằm dưới description, không chen vào head để title không bị ép.
- Ưu đãi là section trong cột form, ngay trên Delivery note. Server tự áp ưu đãi công khai giảm nhiều nhất khi vào trang nếu người dùng chưa bỏ chọn. Danh sách chỉ gồm promotion không có code đang hoạt động; mỗi hàng có tên, giá trị, số tiền tiết kiệm thật và điều kiện (đơn tối thiểu, hạn dùng). Chọn một ưu đãi tại một thời điểm; hàng đang dùng có radio checked và nhãn `Đang dùng`.
- Ưu đãi không đủ điều kiện nằm trong disclosure `Không đủ điều kiện`, không có radio, kèm lý do thật: đơn tối thiểu, đã dùng, hết lượt, chỉ khách mới, không khớp sản phẩm, hết ngân sách. Mã riêng nằm trong disclosure `Có mã riêng?`; code không trả về client trừ mã người dùng tự nhập.
- Khi có ưu đãi đang dùng, toolbar phía trên danh sách hiện `Ưu đãi tốt nhất đang được áp dụng` nếu đó là ưu đãi tốt nhất, và action `Bỏ ưu đãi`. Bỏ ưu đãi được ghi nhớ trong session để reload không tự áp lại.
- Order slip là content card đặc: item ảnh 1:1 48px, dòng `Giảm giá`, totals, total `--sn-text-2xl`, CTA primary. Desktop sticky theo `calc(var(--sn-header-stuck) + var(--sn-space-2))`. Mobile là disclosure, CTA trong card ẩn dưới 1024.
- Mobile có fixed bottom bar gồm `Tổng cộng`, total và `Đặt hàng`; bar dùng `--sn-z-sticky`, surface đặc, hairline trên, safe-area padding. ChatDock ẩn trên checkout để không đè CTA; footer checkout có bottom padding bằng chiều cao bar.
- CTA không disabled ở trạng thái nghỉ; click validate, toast và cuộn tới `#shipping-address` hoặc `#payment-method`. Chỉ loading khi request chạy.
- Ảnh order item lấy `image_url` trước, fallback `/storage/{image_path}`, cuối cùng default; `width`/`height`/`alt=""`/`onError` để không CLS và không lặp tên.
- Legal note dưới CTA dùng `--sn-text-xs` muted, căn trái, không middle dot; note tiền tệ là hai câu. Trust dùng check icon, không dùng lock cho "Đổi trả".
- Không card lồng card; không glass cho content; không thêm claim, delivery date hay badge mới. Ảnh 375/768/1024/1440, light/dark, zoom 200%, reduced motion, empty/processing/promo error/promo disabled phải qua.

### 6.12 Chat 1-1 trong dock

- Dock là **glass slab duy nhất**; thread, list và composer giữ bề mặt đặc. Một pane tại một thời điểm: danh sách hoặc thread. Desktop 432px, mobile sheet 85dvh; launcher và tab bar giữ nguyên.
- Header thread: back trên mobile, avatar 40, tên `--sn-text-base` 600, status `--sn-text-xs` muted. Chấm success 6px chỉ khi online; bỏ icon store. Order strip là band hairline, icon receipt, mã đơn, link accent.
- Thread là **sổ đối thoại hai giọng**: nền `--sn-color-canvas`, kẻ ngày `Hôm nay`, `Hôm qua`, `dd/mm` với hairline hai bên. Incoming là khối `--sn-color-surface` không viền; outgoing là khối `--sn-color-accent` với chữ `--sn-color-on-accent`; error là `danger-wash`. Không border bubble, không tail, không card lồng.
- Meta thời gian dùng `--sn-text-2xs` muted, tabular; trạng thái `Đang gửi` đến từ optimistic message. Không hiện bubble typing của đối phương khi mình đang gửi.
- Composer là bar đặc, hairline trên, field content bo `--sn-radius-control` 12, nút gửi accent. Hint `Enter để gửi` chỉ hiện khi focus desktop; padding bottom cộng `env(safe-area-inset-bottom)`.
- List: search full width, dòng đếm thật `n cuộc trò chuyện`, row phẳng, active `surface-sunken`, unread pill accent. Empty dùng icon 20px muted, không icon tile.
- States: loading skeleton, empty, full, sending, error. Ảnh 375/768/1024/1440, light/dark, zoom 200%, reduced motion.

### 6.13 Trang danh mục

- `/danh-muc` là **directory**, không phải landing: `PageHeader` + các nhóm danh mục gốc xếp dọc, ngăn bằng hairline, không card. Mỗi nhóm có media 56px (ảnh thật hoặc icon `Store`), tên, số sản phẩm thật và lưới danh mục con 1/2/3/4 cột. Không glass, không shadow cho hàng nội dung.
- `/danh-muc/{slug}` là **product record theo danh mục**: breadcrumb `Market / Danh mục / …`, H1, mô tả và ảnh danh mục nếu có, chip danh mục con, rồi product grid. Ảnh hero là media card 16:9, chỉ dùng khi `image_url` tồn tại; thiếu ảnh thì bỏ cột media, không dùng ảnh giả.
- Sản phẩm của trang cha gồm **toàn bộ danh mục con**; số sản phẩm trong directory và chip cũng tính theo cây con. Không hiển thị số liệu ước lượng.
- Bộ lọc giữ đầy đủ brand, giá, rating, tình trạng, sort và phân trang như `/search`; danh mục đang xem là **khoá**, không hiện lại nhóm filter danh mục và không nhận `category_ids` từ query.
- `slug` tự sinh từ tên tiếng Việt, unique, giữ ổn định khi đổi tên; admin không sửa slug. Danh mục inactive hoặc slug lạ trả 404.
- Product card tái dùng `ProductCard`; filter rail tái dùng `FilterRail`; mobile dùng sheet. Empty state nêu lý do và link về `/danh-muc`. Không thêm badge, rating hay claim mới.
- Trang công khai, không yêu cầu đăng nhập. Nav `Danh mục` trỏ `/danh-muc`; shelf trang chủ và breadcrumb PDP trỏ thẳng `/danh-muc/{slug}`. Ảnh 375/768/1024/1440, light/dark, zoom 200%, reduced motion phải qua.

### 6.14 Trang khuyến mãi

- `/promotion` là **promotion board**: PageHeader + band Flash Sale đang chạy + danh sách ưu đãi public. Không hero marketing, không card nội dung.
- Flash Sale tái dùng `FlashSaleModule`: countdown thật, product grid thật, link sản phẩm về PDP. Không có event active thì bỏ toàn bộ band.
- Promotion ledger dùng hairline, không phải 3 card bằng nhau: cột trái là giá trị lớn (`37%`, `52.368 ₫`, `Miễn phí`), cột giữa là tên + mô tả + điều kiện, cột phải là hạn dùng + CTA `Mua sắm` + `Chi tiết`.
- Chỉ hiện promotion `publiclyVisible`: active, trong thời gian, chưa hết lượt/ngân sách, không có code riêng đang active. Ưu đãi không còn dùng được bị ẩn hoàn toàn.
- Filter loại bằng `Tabs variant="filter"` với count thật; sort `Sắp hết hạn` mặc định, `Mới nhất`. Không hiện budget/spent/usage nội bộ.
- `/promotion/{promotion}` là promotion record: breadcrumb, giá trị lớn, mô tả, hạn dùng, ledger điều kiện, phạm vi áp dụng (category chip hoặc product grid), terms. Promotion không public trả 404.
- CTA đi theo phạm vi: có category thì `/danh-muc/{slug}`, có product thì `/search`, không target thì `/search`. Không có nút “áp dụng” giả khi chưa có giỏ hàng.
- Nav `Promotions` trỏ `/promotion`; band Flash Sale trên trang chủ có link `Xem tất cả ưu đãi`. Ảnh 375/768/1024/1440, light/dark, zoom 200%, reduced motion phải qua.

### 6.15 Trang thông báo

- `/user/notifications` là **inbox dùng chung cho bốn role**: Customer dùng `AccountLayout`; Admin, Seller, Shipper dùng `WorkspaceLayout`, giữ topbar bell. Trang nhận `role`, `layout`, `workspace_home`; shipper không có breadcrumb Dashboard vì dashboard legacy.
- Header chỉ có title, count unread/total và action "Đánh dấu tất cả đã đọc"; không eyebrow, không mô tả chung. `unread_count` và `total_count` do backend trả theo role, không theo tab.
- Tab lấy từ type thật của role: customer `All/Unread/Orders/Offers/Updates`; seller thêm `Products/Reviews/Payments/Account`; admin `Moderation/Orders/Catalog/Wallet/System`; shipper `Deliveries/Payments/System`. Không hard-code tab customer.
- Danh sách là **ledger theo ngày**, không card từng row: group `Hôm nay`, `Hôm qua`, `dd/mm/yyyy`; mỗi row có cột category (icon 16px inline + nhãn là **bucket tab của role**, không phải vocabulary thứ hai), body (title link/button, content 2 dòng, mark read) và time rail `HH:mm` tabular kèm nút xoá. Không icon tile, không chấm unread; unread là title 600 + chữ "Chưa đọc" accent + thanh accent 2px ở mép trái row.
- Category lấy từ `NotificationType::category()`, tone chỉ cho trạng thái thật (`wallet approved` success, `wallet rejected` danger, system/security warning). Nhãn row lấy `bucket` do backend tính từ chính map tab, nên tab và nhãn row dùng cùng một vocabulary. Title/content vẫn là dữ liệu backend; UI chỉ dịch nhãn bucket, tab và empty; marker markdown đơn giản bị bỏ khi hiển thị, không sửa dữ liệu.
- Mark read khi mở title: title là link khi có `action_url`, là button khi không có; cả hai đều mark read cho row chưa đọc. Nút mark read giữ cho row chưa đọc. Xoá từng row dùng `ConfirmDialog` + `DELETE /api/notifications/{id}`, nút xoá nằm cạnh giờ; giảm count và bỏ row.
- Empty là band phẳng, icon `BellOff` inline, copy theo role; filtered empty đổi heading thành "Không có thông báo phù hợp bộ lọc này", có "Xem tất cả". Footnote "Hiển thị 100 thông báo gần nhất." chỉ hiện ở tab All, không icon.
- Mark-all lọc theo role. Mobile: category + time thành meta line, body xuống dưới; tab cuộn ngang. Không glass trên nội dung; control là Button/IconButton/Tabs/Dialog primitive.
- Ảnh 375/768/1024/1440, light/dark, zoom 200%, reduced motion, 4 role, empty/full/unread/read/delete confirm phải qua.

### 6.16 Trang xác thực

- Auth dùng hai biến thể: **split** cho Login, Register, SellerRegister, ShipperRegister; **centered** cho Forgot, Reset, Confirm, Verify. Cả hai dùng chung form board và utility row.
- Split desktop: panel trái `--sn-color-canvas-alt` + hairline phải, form board phải rộng 26.25rem hoặc 37.5rem. Mobile ẩn panel, giữ brand lockup gọn trong form board.
- Form board là bề mặt đặc: `--sn-color-surface`, hairline, radius `--sn-radius-xl` 12, padding 24/32, không shadow, không glass. Mobile giữ board nhưng thu padding.
- Brand panel text-only: brand lockup, role label, một câu display là `<p>` (không H1), mô tả, trust ledger, hotline/email thật. Không dùng H1 thứ hai.
- Utility row gồm `Về cửa hàng` + language switcher, là **bề mặt kính duy nhất** của auth: `.sn-glass-surface` + radius pill, tint, blur, hairline, inset highlight, shadow-glass; control bên trong dùng `surface="glass"`. Form và panel không blur.
- Utility glass có đủ ba fallback (`@supports`, `prefers-reduced-transparency`, `forced-colors`); reduced motion tắt transition của link.
- Từ 768px, auth là **app shell cao đúng viewport**: `height: 100dvh`, `overflow: hidden`; utility row và brand đứng yên, chỉ form board cuộn khi nội dung dài. Form board dùng `flex: 0 1 auto`, `min-height: 0`, `overflow-y: auto`, `overscroll-behavior: contain`, `scrollbar-gutter: stable`; form ngắn ôm nội dung và căn giữa. Panel trái được cuộn nội bộ khi viewport thấp.
- Dưới 768px, auth trả về trang cuộn tự nhiên: shell `height: auto`, form board `overflow: visible`, không nested scroll để tránh lỗi bàn phím mobile.
- VerifyEmail dùng H1 thật qua `ResultState headingLevel={1}`, không lặp heading. Seller/Shipper dùng section head hairline + icon inline, không đánh số bước.
- Mọi chuỗi auth đi qua `useTranslation()`, có key trong cả `vi.json` và `en.json`; Head title, label, placeholder, lỗi client, brand panel và trust points đều dịch.
- Ảnh 375/768/1024/1440, light/dark, zoom 200%, reduced motion, reduced transparency, forced colors phải qua.

### 6.16 Account shell

- `AccountLayout` dùng `AccountHeader` (không dùng `PageHeader` của workspace). Header là **record masthead**: breadcrumb, H1 `headline-2` 28px + count badge, description tối đa measure prose, actions bên phải từ 1024; đáy là hairline `--sn-color-border-strong`. Không eyebrow trên mọi trang account.
- Body desktop 1024 là grid 220px + content. Rail là **account directory** đặc: `--sn-color-surface`, hairline, radius 12, padding 8, sticky ở `calc(var(--sn-header-stuck) + var(--sn-space-2))`; không glass, không shadow.
- Directory chia 3 nhóm có nhãn chữ thường 11px: **Mua sắm** (Đơn hàng, Ví, Địa chỉ), **Tài khoản** (Hồ sơ, Mật khẩu, Thông báo, Tin nhắn), **Tuỳ chọn** (Cài đặt). Nhóm ngăn bằng hairline; tab cao 36, icon 16, label ellipsis, badge chat giữ nguyên.
- Active là `accent-wash` + chữ/icon `accent-text` + thanh accent 2px inset trái; hover `surface-sunken`; focus ring inset -2. Không chấm, không card lồng.
- Dưới 1024 rail ẩn; trigger full-width là `Button variant="secondary"` hiện icon + tên mục đang mở + chevron. Bấm mở `Sheet side="left"` với tiêu đề `Tài khoản`, cùng directory, row 40px, focus trap và Escape. Không còn dải pill cuộn ngang.
- Trang Settings truyền `SettingsTabs` qua prop `subnav`; subnav nằm ở đầu content column, ngang hàng card nội dung (dưới trigger trên mobile), style underline 36px không icon, active 2px accent. Rail `Cài đặt` dùng `aria-current="true"` (section), tab settings dùng `aria-current="page"` (trang); không đặt subnav lần hai trong content.
- ChatDock ẩn trên account pages để bubble không đè bảng/form; vào chat qua mục `Tin nhắn` trong directory. Các storefront page khác vẫn mount dock một lần trong `StorefrontLayout`.
- Không thêm avatar/identity, route hay mục mới. `Hồ sơ` ở rail (`/user/profile`) và `Hồ sơ` ở subnav settings (`/settings/profile`) là hai route cũ, giữ nguyên.
- Ảnh 375/768/1024/1440, light/dark, zoom 200%, reduced motion: trigger, sheet mở, active, unread badge phải qua.

## 7. Motion

- Duration: instant 90ms · fast 150ms · base 180ms · slow 240ms · reveal 320ms.
- Easing: `--sn-ease-standard`, `--sn-ease-out`, `--sn-ease-in-out`; stagger 40ms.
- Chỉ animate `background-color`, `border-color`, `color`, `opacity`, `transform` ngắn. Không loop vô hạn trừ spinner/skeleton có mục đích.
- Hero trang chủ: wash scale 1.16 → 1.08 trong 20s một lần; panel và ảnh rise 320ms, stagger 80/160/220/280ms; tắt hoàn toàn khi `prefers-reduced-motion`.
- `base/a11y.css` tắt animation/transition khi `prefers-reduced-motion: reduce` (file duy nhất được dùng `!important`).

## 8. Icon & hình ảnh

- **Lucide** là bộ icon duy nhất; không trộn Boxicons/FontAwesome, không tự vẽ SVG icon.
- Size: xs 14 · sm 16 · md 20 · lg 24; stroke mặc định 1.75–2.
- Icon-only button phải có `aria-label`; icon trang trí `aria-hidden="true"`.
- Ảnh sản phẩm: card 1:1 (khớp asset 900×900), gallery 4:5; mỗi component giữ một tỷ lệ nhất quán, `object-fit: cover`, có `aspect-ratio` để tránh layout shift.
- Không fake screenshot bằng `<div>`, không overlay pill/tag lên ảnh.

## 9. Nội dung & giọng điệu

- Tiếng Việt là mặc định; mọi key phải có trong cả `lang/vi.json` và `lang/en.json`.
- Câu ngắn, cụ thể, hướng hành động. Không dùng “Nâng tầm”, “Liền mạch”, “Bứt phá”, “Không chỉ là… mà còn…”.
- Không em-dash/en-dash trong chuỗi hiển thị; dùng hyphen.
- Không emoji, không “01 / 02 / 03”, không số liệu bịa.
- CTA ≤ 3 từ ở desktop; một CTA chính mỗi viewport.

## 10. Trạng thái

Mỗi page có dữ liệu phải xử lý:

| Trạng thái | Cách dùng |
|---|---|
| Loading | `Skeleton`/`SkeletonText`; `Table` có skeleton rows; không spinner toàn trang. |
| Empty | `EmptyState` hoặc `empty` prop của `Table`/`DataTable`; nêu lý do + hành động nếu có. |
| Error | `ErrorState` hoặc `Alert tone="danger"`; giữ dữ liệu cũ nếu có thể. |
| Success | `ResultState` (success/pending/failure/cod) hoặc `Toast`; không thay toàn trang bằng màu xanh. |

Không hiển thị `[object Object]`, `NaN`, `undefined`; QA Dusk kiểm tra các chuỗi này.

## 11. Accessibility

- `:focus-visible` toàn cục: outline 2px `--sn-color-focus`, offset 2px.
- Skip link `.sn-skip-link` ở Storefront/Auth/Workspace → `#main-content`; `main` có `tabIndex={-1}`.
- Nav dùng `aria-current="page"`; pagination `role="navigation"`; dialog dùng Radix (focus trap + Escape).
- Icon-only button có `aria-label`; form label luôn hiển thị, error dưới field.
- Contrast spot-check AA: body 4.5:1, chữ lớn 3:1; không dùng `text-faint` cho nội dung quan trọng.
- Bàn phím: tab qua mọi control, không bẫy focus ngoài dialog.
- QA: 375–1440, light/dark, zoom 200%, reduced motion.

## 12. Anti-slop checklist

- [ ] Không gradient trang trí (trừ layered tint của glass và skeleton shimmer có mục đích).
- [ ] Không indigo/violet, không palette Tailwind mặc định.
- [ ] Không serif, không italic nhấn mạnh, không highlight vàng.
- [ ] Glass chỉ trên chrome nổi, không glass cho card nội dung, không glow, không blur lồng nhiều lớp.
- [ ] Mỗi vùng tối đa một lớp blur; control trong kính dùng `--sn-glass-field`, không blur.
- [ ] Bề mặt kính có đủ ba fallback đặc và đạt AA khi đặt trên ảnh tối.
- [ ] Không dùng glass để che hierarchy yếu; bỏ blur mà bố cục vẫn rõ thì mới đúng.
- [ ] Không card nội dung thường bo ≥16px; media card 16 và slab kính 20 là ngoại lệ, shadow lớn chỉ cho lớp nổi.
- [ ] Không badge/pill spam; không chip cho mọi nhãn.
- [ ] Không icon tự vẽ/emoji/số thứ tự trang trí.
- [ ] Không card lồng card; không card cho từng dòng bảng.
- [ ] Không kicker in hoa trên mọi heading.
- [ ] Không status dot nhấp nháy vô hạn, không spinner wobble.
- [ ] Không callout viền trái màu mè, không icon tile pastel.
- [ ] Không số liệu bịa, không copy AI.
- [ ] Không em-dash/en-dash trong chuỗi hiển thị.
- [ ] Không heading trung tâm + 3 card bằng nhau + “Tìm hiểu thêm”.

## 13. File map

```
resources/css/
├── app.css                  # layer order + import
├── fonts.css                # Be Vietnam Pro self-host
├── tokens/
│   ├── primitive.css        # palette gốc (hex duy nhất)
│   ├── semantic.css         # role token + light/dark
│   └── scale.css            # type, space, size, radius, shadow, motion, z
├── base/
│   ├── reset.css            # reset parity (thay Tailwind preflight)
│   ├── typography.css
│   ├── forms.css
│   └── a11y.css             # focus-visible, skip link, reduced motion
├── components/              # 10 file primitive toàn cục
│   ├── button.css  field.css  file-dropzone.css  glass.css  overlay.css
│   ├── feedback.css  navigation.css  data.css  status.css  typography.css
├── layouts/
│   ├── storefront.css  auth.css  account.css  workspace.css
└── utilities.css            # utility cuối cùng; không lạm dụng
```

CSS Modules nằm cạnh page/component (`*.module.css`), chỉ chứa layout/visual đặc thù; primitive dùng class `sn-*` toàn cục.

Bề mặt kính của chrome workspace nằm ở `components/glass.css` (`.sn-glass-surface`, có đủ ba fallback). Dock vẫn ở `layouts/storefront.css` và menu ở `components/overlay.css`; Phase 9 sẽ chuyển nốt hai consumer này sang primitive chung.

## 14. Quy tắc kỹ thuật

- Không Tailwind, không `@apply`, không `!important` ngoài `utilities.css`/`base/a11y.css`.
- Không hex/rgb/hsl ngoài `tokens/primitive.css`; không token primitive trong component.
- Bề mặt kính mới chỉ dùng token `--sn-glass-*`, kèm đủ ba fallback (`@supports`, `prefers-reduced-transparency`, `forced-colors`); không thêm alpha ngoài `tokens/`.
- Không đặt `backdrop-filter` trên container cuộn dài hoặc lồng trong slab khác.
- `html[data-js]` được set trong `app.blade.php` cho progressive enhancement; chỉ dùng để ẩn control hover-only (quick action), không ẩn nội dung chính.
- Class CSS Module đặt camelCase; compose bằng `cx` từ `@/lib/cx`.
- `npm run check:css` strict; `types`, `format:check`, `lint`, `build`, `build:ssr`, `php artisan test` trước khi commit.
- Dusk QA: `php artisan dusk --filter=Phase12QaTest` với `.env.dusk.local` + DB QA local.
