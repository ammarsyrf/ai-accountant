# Open Decisions — AI Accountant

| ID | Pertanyaan | Status / Default Aman |
|---|---|---|
| OQ-01 | Scope folder/label Gmail & Outlook | Default: filter pengirim `from:(...)` dari `sender_registry` / `provider_domains` |
| OQ-02 | Auto-post vs review-first mode | Default: transaksi email masuk `confirmed` di dashboard MVP; ledger posting opsional |
| OQ-03 | Confidence threshold LLM fallback | Default: `confidence < 0.7` → `needs_review` |
| OQ-04 | Format import statement pertama | Default: CSV/XLSX generic + template bank lokal |
| OQ-05 | Foreign currency | Default: simpan nominal asli + kurs `fx_rates` + estimasi IDR |
| OQ-06 | Asset valuation | Default: manual |
| OQ-07 | Retensi data email & dokumen | Belum diputuskan (konfigurabel) |
| OQ-08 | Target backup RPO/RTO | Default: backup harian lokal sebelum perubahan besar |
