# Security Design — AI Accountant

## 1. Autentikasi & Session
- Single-owner authentication, session regeneration saat login, invalidation saat logout, throttling login.
- Cross-owner isolation via `BelongsToOwner` scope dan Policy.

## 2. Enkripsi Data Sensitif
- Token OAuth dienkripsi dengan `EncryptedCredential`.
- Kolom sensitif (`source_messages.subject`, `source_messages.snippet`, `source_messages.body_encrypted`, `extraction_results.extracted_json`, `extraction_items.raw_item_json`, `documents.extracted_text`) dienkripsi at rest menggunakan `SafeEncryptedString` / `SafeEncryptedArray`.
- Command migrasi data lama: `php artisan app:encrypt-legacy-sensitive-columns [--dry-run]`.

## 3. Privacy & Least Privilege
- `GmailMessageFetcher` hanya menarik email dari domain terdaftar (`from:(...)`).
- `EmailRelevanceFilter` mem-parse domain header `From` dan hanya menerima domain persis atau subdomain sah (menolak domain spoof seperti `bca.co.id.evil.com`).
- Hard delete user (`User::delete()`) membersihkan seluruh data domain terkait secara cascade.
