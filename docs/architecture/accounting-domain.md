# Accounting Domain Design — AI Accountant

## 1. Prinsip Inti
- **Accrual basis & double-entry bookkeeping** untuk modul `Accounting`.
- **Immutable posted journals:** `JournalEntry` yang sudah `posted` tidak dapat diedit/dihapus; koreksi wajib melalui reversal journal (`reversal_of_id`).
- **Decoupled MVP:** transaksi manual dan hasil email (`confirmed`) langsung terhitung di dashboard (`Transaction::counted()`) dan dapat diedit/dihapus langsung tanpa wajib posting jurnal.

## 2. Contoh Debit / Kredit
1. **Expense (Makan Siang Rp 50.000 dari Bank BCA):**
   - Debit: `Expense: Food & Dining` Rp 50.000
   - Kredit: `Asset: Bank BCA` Rp 50.000
2. **Income (Gaji Rp 10.000.000 masuk Bank BCA):**
   - Debit: `Asset: Bank BCA` Rp 10.000.000
   - Kredit: `Income: Salary` Rp 10.000.000
3. **Internal Transfer (Bank BCA → GoPay Rp 500.000):**
   - Debit: `Asset: GoPay` Rp 500.000
   - Kredit: `Asset: Bank BCA` Rp 500.000
   - *Tidak memengaruhi laporan Income/Expense.*
4. **Credit Card Purchase & Settlement (Belanja Rp 1.000.000, lalu bayar tagihan dari BCA):**
   - Saat transaksi: Debit `Expense` Rp 1.000.000 / Kredit `Liability: Credit Card` Rp 1.000.000.
   - Saat bayar tagihan: Debit `Liability: Credit Card` Rp 1.000.000 / Kredit `Asset: Bank BCA` Rp 1.000.000.
5. **Opening Balance (Saldo awal BCA Rp 5.000.000):**
   - Debit: `Asset: Bank BCA` Rp 5.000.000
   - Kredit: `Equity: Opening Balance` Rp 5.000.000
