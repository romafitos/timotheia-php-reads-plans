# JAN-099 PHP $15 — status 24 Dec 2026
Claimed 23 Dec malam (claim id JAN-099:0xb4c12825488e03727ce7313b387dad0061aef1e9:1), proof BELUM disubmit (cluster_limit).
Spec: task text API /api/drachme/tasks/JAN-099 (details/JAN-099.json) + reference JS SDK https://api.timotheia.com/sdk/timotheia.mjs reads/plans surface + live endpoint verification.
Build: zero-dep PHP 8.1+ client, permukaan sama persis dengan port Java JAN-097, local validation, typed errors, transport injectable.
Test: static PHP 8.3.13 (~/workspace/.toolchain/php; VM awalnya tanpa php, apt mirror diblokir) — php -l bersih 2/2, tests/run.php mock 20 passed 0 failed.
Live: endpoint yang sama diverifikasi via python 24 Dec (200 + plan steps). Demo PHP live dari VM gagal egress proxy (stream tidak baca env proxy) — bukan error kode, mock test hijau.
Proof ref siap (setelah publish repo publik): https://github.com/romafitos/timotheia-php-reads-plans — BELUM dibuat/publish, submit hanya saat cluster_limit lepas + perintah bos.
