# Design System — AI Accountant

**Produk:** AI Accountant (Personal Finance, Wealth Management & Double-Entry Accounting)
**Dials:** `ENERGY 1` (Tenang) | `RHYTHM 1` (Grid buku besar terstruktur) | `MOTION 1` (Hanya hover & focus)
**Bahasa UI:** Bahasa Indonesia konsisten di seluruh antarmuka.

## Palet Warna & Kontras (Terverifikasi WCAG AA & 1.4.11)

| Token | Light Mode (Default) | Dark Mode (`.dark`) | Rasio Kontras |
|---|---|---|---|
| Canvas | `stone-50` (`#FAFAF9`) | `zinc-950` (`#09090B`) | — |
| Surface / Card | `white` (`#FFFFFF`) | `zinc-900` (`#18181B`) | — |
| Primary Ink | `stone-900` (`#1C1917`) | `zinc-50` (`#FAFAFA`) | 16.74:1 / 19.06:1 |
| Secondary Ink | `stone-600` (`#57534E`) | `zinc-400` (`#A1A1AA`) | 7.63:1 / 6.91:1 |
| Muted Ink | `stone-500` (`#78716C`) | `zinc-400` (`#A1A1AA`) | 4.80:1 / 6.91:1 |
| Control Border | `stone-500` (`#78716C`) | `zinc-500` (`#71717A`) | 4.80:1 / 3.67:1 (>= 3:1) |
| Structural Divider | `stone-200` (`#E7E5E4`) | `zinc-800` (`#27272A`) | Non-interactive |
| Primary Action | `teal-800` (`#115E59`) + `white` | `teal-400` (`#2DD4BF`) + `teal-950` (`#042F2E`) | 7.58:1 / 7.77:1 |
| Focus Outline | `#0F766E` (`2px`, offset `2px`) | `#2DD4BF` (`2px`, offset `2px`) | >= 3:1 |

## Aturan Komponen & Responsif
- **Radius:** `rounded-xl` untuk kartu & modal, `rounded-lg` untuk tombol, input, select, dan tautan navigasi, `rounded-md` untuk badge ringkas. Tanpa penggunaan `rounded-full` seragam.
- **Tanpa Ornamen Berlebih:** Tanpa gradien dekoratif pada kartu header, tanpa blurred orb, tanpa glow merata.
- **Tipografi & Angka:** System sans-serif + `tabular-nums` pada seluruh nominal, tanggal, persentase, dan jumlah baris.
- **Target Sentuh:** Seluruh elemen interaktif (tombol, input, select, tautan navigasi, tombol tutup) minimal `min-h-11` (`44px`; tombol ikon `min-h-11 min-w-11`).
- **Navigasi Responsif:** Top header ringkas dengan menu drawer pada mobile (`< lg`), sidebar penuh pada desktop (`lg:`), plus tautan `Lewati ke konten utama`.
- **State Aksesibel:** Pesan error memakai `role="alert"` dengan teks jelas (bukan warna saja); setiap daftar memiliki empty state yang menyebutkan penyebab dan langkah berikutnya.
