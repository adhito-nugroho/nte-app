<?php
// ================================================================
// [DEPRECATED] Skrip lama: masih berisi 82 baris target 2026
// (total Rp390.277.280.555). Jangan dipakai lagi.
//
// Gunakan: tools/realign-target-2026-server.php
// yang berisi 93 baris / Rp153.471.498.055 dan menghapus seluruh
// target 2026 lama (termasuk penyuluh yang tidak ada di usulan).
// ================================================================
// Impor target 2026 ke DB server. Dijalankan oleh _run-import-target.bat.
// - Penyuluh dicocokkan berdasarkan NAMA (id berbeda antar server/lokal).
// - Komoditas dipetakan ke jenis_produk server; produk kategori yang
//   belum ada (44-54) ditambahkan otomatis bila perlu.
// ================================================================
error_reporting(E_ALL);
ini_set('display_errors', '1');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

function fail(string $msg): void {
    fwrite(STDERR, "[ERROR] $msg\n");
    exit(1);
}

$configPath = 'C:\laragon\www\website-cdk\nte-app\config.php';
if (!is_file($configPath)) {
    fail("config.php server tidak ditemukan: $configPath");
}
require $configPath;

$db = getDB();
$db->set_charset('utf8mb4');

$rows = json_decode(base64_decode('W3sicGVueXVsdWhfaWQiOjEsImtvbW9kaXRhcyI6ImhpYXMiLCJ0YXJnZXRfbnRlIjoiNDIwMDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjI4MDAwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJiYXRhbmcifSx7InBlbnl1bHVoX2lkIjoxLCJrb21vZGl0YXMiOiJiYWdsb2ciLCJ0YXJnZXRfbnRlIjoiMTIwMDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjYwMDAwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJidWFoIn0seyJwZW55dWx1aF9pZCI6MSwia29tb2RpdGFzIjoiamFtdXIiLCJ0YXJnZXRfbnRlIjoiNTQwMDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMzYwMC4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoia2cifSx7InBlbnl1bHVoX2lkIjoxLCJrb21vZGl0YXMiOiJwdXB1ayIsInRhcmdldF9udGUiOiI5NjAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjQ4MDAuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImtnIn0seyJwZW55dWx1aF9pZCI6MSwia29tb2RpdGFzIjoibG9nIiwidGFyZ2V0X250ZSI6IjEyMjUwMDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiI0OS4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoibTMifSx7InBlbnl1bHVoX2lkIjoxLCJrb21vZGl0YXMiOiJobXQiLCJ0YXJnZXRfbnRlIjoiMTIwMDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiODAwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJpa2F0In0seyJwZW55dWx1aF9pZCI6MSwia29tb2RpdGFzIjoiYWdybyIsInRhcmdldF9udGUiOiI2NDI0MzEyNTAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiIxNDI3NjI1MC4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoia2cifSx7InBlbnl1bHVoX2lkIjoxLCJrb21vZGl0YXMiOiJiaWJpdCIsInRhcmdldF9udGUiOiIyMDAwMDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMTAwMDAwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJiYXRhbmcifSx7InBlbnl1bHVoX2lkIjoxLCJrb21vZGl0YXMiOiJvbGFoYW4iLCJ0YXJnZXRfbnRlIjoiOTAwMDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiIxODAwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJrZyJ9LHsicGVueXVsdWhfaWQiOjEsImtvbW9kaXRhcyI6ImJ1YWgiLCJ0YXJnZXRfbnRlIjoiNjYwMDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjE2NTAwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJrZyJ9LHsicGVueXVsdWhfaWQiOjEsImtvbW9kaXRhcyI6Indpc2F0YSIsInRhcmdldF9udGUiOiI3NjgwMDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMzg0LjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJvcmFuZyJ9LHsicGVueXVsdWhfaWQiOjIsImtvbW9kaXRhcyI6ImxvZyIsInRhcmdldF9udGUiOiI4NTAwMDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiI0MC4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoibTMifSx7InBlbnl1bHVoX2lkIjoyLCJrb21vZGl0YXMiOiJobXQiLCJ0YXJnZXRfbnRlIjoiMTAyNzUwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjY4NTAuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImlrYXQifSx7InBlbnl1bHVoX2lkIjoyLCJrb21vZGl0YXMiOiJhZ3JvIiwidGFyZ2V0X250ZSI6IjEzMTg4ODI1MDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiODc3NTAwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJrZyJ9LHsicGVueXVsdWhfaWQiOjIsImtvbW9kaXRhcyI6InRlcm5hayIsInRhcmdldF9udGUiOiIxMzUwMDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiOS4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoiZWtvciJ9LHsicGVueXVsdWhfaWQiOjIsImtvbW9kaXRhcyI6ImJhbWJ1IiwidGFyZ2V0X250ZSI6IjI5MjUwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjE5NTAuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImJhdGFuZyJ9LHsicGVueXVsdWhfaWQiOjMsImtvbW9kaXRhcyI6ImxvZyIsInRhcmdldF9udGUiOiI0NTAwMDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiIxOC4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoibTMifSx7InBlbnl1bHVoX2lkIjozLCJrb21vZGl0YXMiOiJhZ3JvIiwidGFyZ2V0X250ZSI6IjIwMzIwMDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjUwODAwMDAuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImtnIn0seyJwZW55dWx1aF9pZCI6Mywia29tb2RpdGFzIjoidGVybmFrIiwidGFyZ2V0X250ZSI6IjMwMDAwMDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiIxNS4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoiZWtvciJ9LHsicGVueXVsdWhfaWQiOjQsImtvbW9kaXRhcyI6ImxvZyIsInRhcmdldF9udGUiOiIxMTUwMDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjQ2MC4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoibTMifSx7InBlbnl1bHVoX2lkIjo0LCJrb21vZGl0YXMiOiJhZ3JvIiwidGFyZ2V0X250ZSI6IjE3MTAwMDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMzgwMDAwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJrZyJ9LHsicGVueXVsdWhfaWQiOjQsImtvbW9kaXRhcyI6InRlcm5hayIsInRhcmdldF9udGUiOiI5ODc1MDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMzk1LjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJla29yIn0seyJwZW55dWx1aF9pZCI6NCwia29tb2RpdGFzIjoiYmFtYnUiLCJ0YXJnZXRfbnRlIjoiMTg3NTAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjEyNTAwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJiYXRhbmcifSx7InBlbnl1bHVoX2lkIjo1LCJrb21vZGl0YXMiOiJsb2ciLCJ0YXJnZXRfbnRlIjoiNDcxMDAwMDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiIxNTcwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJtMyJ9LHsicGVueXVsdWhfaWQiOjUsImtvbW9kaXRhcyI6ImhtdCIsInRhcmdldF9udGUiOiI5MTU3NTAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiI2MTA1LjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJpa2F0In0seyJwZW55dWx1aF9pZCI6NSwia29tb2RpdGFzIjoiYWdybyIsInRhcmdldF9udGUiOiIxODk4MDYyNTAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMTg0MDUwMC4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoia2cifSx7InBlbnl1bHVoX2lkIjo1LCJrb21vZGl0YXMiOiJ0ZXJuYWsiLCJ0YXJnZXRfbnRlIjoiNDg3MDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMTEuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImVrb3IifSx7InBlbnl1bHVoX2lkIjo1LCJrb21vZGl0YXMiOiJiYW1idSIsInRhcmdldF9udGUiOiIzNzI2MDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiIyNDg0LjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJiYXRhbmcifSx7InBlbnl1bHVoX2lkIjo2LCJrb21vZGl0YXMiOiJiYWdsb2ciLCJ0YXJnZXRfbnRlIjoiNjUwMDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMjYwMDAuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImJ1YWgifSx7InBlbnl1bHVoX2lkIjo2LCJrb21vZGl0YXMiOiJqYW11ciIsInRhcmdldF9udGUiOiI0NzAwMDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiIxNzUwMC4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoia2cifSx7InBlbnl1bHVoX2lkIjo2LCJrb21vZGl0YXMiOiJwdXB1ayIsInRhcmdldF9udGUiOiI0MDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjQwMDAuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImtnIn0seyJwZW55dWx1aF9pZCI6Niwia29tb2RpdGFzIjoibG9nIiwidGFyZ2V0X250ZSI6IjQwMDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjIwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJtMyJ9LHsicGVueXVsdWhfaWQiOjYsImtvbW9kaXRhcyI6ImhtdCIsInRhcmdldF9udGUiOiIxMDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjEwMDAuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImlrYXQifSx7InBlbnl1bHVoX2lkIjo2LCJrb21vZGl0YXMiOiJhZ3JvIiwidGFyZ2V0X250ZSI6IjcwMDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjIwMDAwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJrZyJ9LHsicGVueXVsdWhfaWQiOjYsImtvbW9kaXRhcyI6ImJ1YWgiLCJ0YXJnZXRfbnRlIjoiMjEwMDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMjEwMDAwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJrZyJ9LHsicGVueXVsdWhfaWQiOjgsImtvbW9kaXRhcyI6ImxvZyIsInRhcmdldF9udGUiOiI2Mzc1MDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiIyNS41MDAwIiwic2F0dWFuX3Byb2R1a3NpIjoibTMifSx7InBlbnl1bHVoX2lkIjo4LCJrb21vZGl0YXMiOiJhZ3JvIiwidGFyZ2V0X250ZSI6Ijc3MDg1MDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMTcxMzAwMC4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoia2cifSx7InBlbnl1bHVoX2lkIjo4LCJrb21vZGl0YXMiOiJ0ZXJuYWsiLCJ0YXJnZXRfbnRlIjoiMjQwMDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMi4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoiZWtvciJ9LHsicGVueXVsdWhfaWQiOjksImtvbW9kaXRhcyI6ImphbXVyIiwidGFyZ2V0X250ZSI6IjcyMDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiNDgwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJrZyJ9LHsicGVueXVsdWhfaWQiOjksImtvbW9kaXRhcyI6ImFncm8iLCJ0YXJnZXRfbnRlIjoiMzM3NTAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiNzUwMC4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoia2cifSx7InBlbnl1bHVoX2lkIjoxMCwia29tb2RpdGFzIjoibG9nIiwidGFyZ2V0X250ZSI6IjMwMDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjIwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJtMyJ9LHsicGVueXVsdWhfaWQiOjEwLCJrb21vZGl0YXMiOiJhZ3JvIiwidGFyZ2V0X250ZSI6IjU0MDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjEyMDAwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJrZyJ9LHsicGVueXVsdWhfaWQiOjEwLCJrb21vZGl0YXMiOiJ0ZXJuYWsiLCJ0YXJnZXRfbnRlIjoiMjAwMDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMi4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoiZWtvciJ9LHsicGVueXVsdWhfaWQiOjExLCJrb21vZGl0YXMiOiJsb2ciLCJ0YXJnZXRfbnRlIjoiMjY4NDg1MDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjE3OC45OTAwIiwic2F0dWFuX3Byb2R1a3NpIjoibTMifSx7InBlbnl1bHVoX2lkIjoxMSwia29tb2RpdGFzIjoiYWdybyIsInRhcmdldF9udGUiOiIxNzIyMDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjQ5MjAwMC4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoia2cifSx7InBlbnl1bHVoX2lkIjoxMiwia29tb2RpdGFzIjoibG9nIiwidGFyZ2V0X250ZSI6IjIwMDAwMDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiI2Ny4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoibTMifSx7InBlbnl1bHVoX2lkIjoxMiwia29tb2RpdGFzIjoiYWdybyIsInRhcmdldF9udGUiOiIxMzY4MDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjM0MjAwMC4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoia2cifSx7InBlbnl1bHVoX2lkIjoxMiwia29tb2RpdGFzIjoiYmFtYnUiLCJ0YXJnZXRfbnRlIjoiMjAwMDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMTAwMC4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoiYmF0YW5nIn0seyJwZW55dWx1aF9pZCI6MTIsImtvbW9kaXRhcyI6InBhZGkiLCJ0YXJnZXRfbnRlIjoiMzkwMDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjYwMDAwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJrZyJ9LHsicGVueXVsdWhfaWQiOjEzLCJrb21vZGl0YXMiOiJsb2ciLCJ0YXJnZXRfbnRlIjoiMjQ5NDAwMDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiIxMzM5LjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJtMyJ9LHsicGVueXVsdWhfaWQiOjEzLCJrb21vZGl0YXMiOiJobXQiLCJ0YXJnZXRfbnRlIjoiMjEwNzgwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMzUxMzAuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImlrYXQifSx7InBlbnl1bHVoX2lkIjoxMywia29tb2RpdGFzIjoiYWdybyIsInRhcmdldF9udGUiOiIzNDU1NTcxNjAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiI3Njc5MDQ4LjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJrZyJ9LHsicGVueXVsdWhfaWQiOjEzLCJrb21vZGl0YXMiOiJiYW1idSIsInRhcmdldF9udGUiOiIzMDM4MzAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMTMyMTAuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImJhdGFuZyJ9LHsicGVueXVsdWhfaWQiOjEzLCJrb21vZGl0YXMiOiJwYWRpIiwidGFyZ2V0X250ZSI6IjUwMzM5MDU1LjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6Ijc3NDQuNDcwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImtnIn0seyJwZW55dWx1aF9pZCI6MTYsImtvbW9kaXRhcyI6ImFncm8iLCJ0YXJnZXRfbnRlIjoiNDIwMDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjEwNTAwMC4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoia2cifSx7InBlbnl1bHVoX2lkIjoxNywia29tb2RpdGFzIjoibG9nIiwidGFyZ2V0X250ZSI6IjI2NDAwMDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiI4OC4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoibTMifSx7InBlbnl1bHVoX2lkIjoxNywia29tb2RpdGFzIjoiaG10IiwidGFyZ2V0X250ZSI6IjMwNDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjE1MjAuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImlrYXQifSx7InBlbnl1bHVoX2lkIjoxNywia29tb2RpdGFzIjoiYWdybyIsInRhcmdldF9udGUiOiIxNzIwMDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjM0MDAwMC4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoia2cifSx7InBlbnl1bHVoX2lkIjoxNywia29tb2RpdGFzIjoiYmFtYnUiLCJ0YXJnZXRfbnRlIjoiNDAwMDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMjAwMC4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoiYmF0YW5nIn0seyJwZW55dWx1aF9pZCI6MTcsImtvbW9kaXRhcyI6InBhZGkiLCJ0YXJnZXRfbnRlIjoiMTY3NzAwMDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMjU4MDAwMC4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoia2cifSx7InBlbnl1bHVoX2lkIjoxOCwia29tb2RpdGFzIjoiYmFnbG9nIiwidGFyZ2V0X250ZSI6IjQ1MDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMTUwMDAuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImJ1YWgifSx7InBlbnl1bHVoX2lkIjoxOCwia29tb2RpdGFzIjoiamFtdXIiLCJ0YXJnZXRfbnRlIjoiOTAwMDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiI2MDAuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImtnIn0seyJwZW55dWx1aF9pZCI6MTgsImtvbW9kaXRhcyI6ImxvZyIsInRhcmdldF9udGUiOiI2MDAwMDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiIyMC4wMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoibTMifSx7InBlbnl1bHVoX2lkIjoxOCwia29tb2RpdGFzIjoiYWdybyIsInRhcmdldF9udGUiOiIxMDAwMDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiIyNTAwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJrZyJ9LHsicGVueXVsdWhfaWQiOjE4LCJrb21vZGl0YXMiOiJ0ZXJuYWsiLCJ0YXJnZXRfbnRlIjoiMjI1MDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiNzUuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImVrb3IifSx7InBlbnl1bHVoX2lkIjoxOCwia29tb2RpdGFzIjoiYmFtYnUiLCJ0YXJnZXRfbnRlIjoiNTAwMDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiIyNTAwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJiYXRhbmcifSx7InBlbnl1bHVoX2lkIjoxOCwia29tb2RpdGFzIjoicGFkaSIsInRhcmdldF9udGUiOiI3MTUwMDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjExMDAwMDAuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImtnIn0seyJwZW55dWx1aF9pZCI6MTksImtvbW9kaXRhcyI6ImxvZyIsInRhcmdldF9udGUiOiIzNzUwMDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMTI1LjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJtMyJ9LHsicGVueXVsdWhfaWQiOjE5LCJrb21vZGl0YXMiOiJhZ3JvIiwidGFyZ2V0X250ZSI6IjIxMDAwMDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMjI1MDAwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJrZyJ9LHsicGVueXVsdWhfaWQiOjE5LCJrb21vZGl0YXMiOiJiYW1idSIsInRhcmdldF9udGUiOiIyMDAwMDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiIxMDAwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJiYXRhbmcifSx7InBlbnl1bHVoX2lkIjoxOSwia29tb2RpdGFzIjoicGFkaSIsInRhcmdldF9udGUiOiIxMzY1MDAwMDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiIyMTAwMDAwLjAwMDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJrZyJ9LHsicGVueXVsdWhfaWQiOjI0LCJrb21vZGl0YXMiOiJobXQiLCJ0YXJnZXRfbnRlIjoiNjAwMDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiI0MDAuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImlrYXQifSx7InBlbnl1bHVoX2lkIjoyNCwia29tb2RpdGFzIjoiYWdybyIsInRhcmdldF9udGUiOiI0ODg4MDAwMDAwLjAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjEwNDAwMDAuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImtnIn0seyJwZW55dWx1aF9pZCI6MjQsImtvbW9kaXRhcyI6InRlcm5hayIsInRhcmdldF9udGUiOiIyNjI1MDAwMDAuMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiNzUuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImVrb3IifSx7InBlbnl1bHVoX2lkIjoyNCwia29tb2RpdGFzIjoibWFkdSIsInRhcmdldF9udGUiOiIyMTAwMDAwMC4wMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiIxMjAuMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImtnIn0seyJwZW55dWx1aF9pZCI6MTAwMSwia29tb2RpdGFzIjoibG9nIiwidGFyZ2V0X250ZSI6IjExMTkwMDAwMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMzczIiwic2F0dWFuX3Byb2R1a3NpIjoibTMifSx7InBlbnl1bHVoX2lkIjoxMDAxLCJrb21vZGl0YXMiOiJhZ3JvIiwidGFyZ2V0X250ZSI6IjM3NTAwMDAwMDAiLCJ0YXJnZXRfanVtbGFoX3Byb2R1a3NpIjoiMjUwMDAwIiwic2F0dWFuX3Byb2R1a3NpIjoia2cifSx7InBlbnl1bHVoX2lkIjoxMDAxLCJrb21vZGl0YXMiOiJiYW1idSIsInRhcmdldF9udGUiOiI3MzQwMDAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjczNCIsInNhdHVhbl9wcm9kdWtzaSI6ImJhdGFuZyJ9LHsicGVueXVsdWhfaWQiOjEwMDEsImtvbW9kaXRhcyI6ImJhZ2xvZyIsInRhcmdldF9udGUiOiIyNTAwMDAwMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiIxMDAwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImJ1YWgifSx7InBlbnl1bHVoX2lkIjoxMDAxLCJrb21vZGl0YXMiOiJ0ZXJuYWsiLCJ0YXJnZXRfbnRlIjoiMTUwMDAwMDAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6IjEwMCIsInNhdHVhbl9wcm9kdWtzaSI6ImVrb3IifSx7InBlbnl1bHVoX2lkIjoxMDAxLCJrb21vZGl0YXMiOiJwdXB1ayIsInRhcmdldF9udGUiOiIyMDAwMDAwMCIsInRhcmdldF9qdW1sYWhfcHJvZHVrc2kiOiI4MDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJrZyJ9LHsicGVueXVsdWhfaWQiOjEwMDEsImtvbW9kaXRhcyI6ImJ1YWgiLCJ0YXJnZXRfbnRlIjoiMTEyNTAwMDAwIiwidGFyZ2V0X2p1bWxhaF9wcm9kdWtzaSI6Ijc1MDAiLCJzYXR1YW5fcHJvZHVrc2kiOiJrZyJ9XQ=='), true);
$localNames = json_decode(base64_decode('eyIxIjoiU3V3aXlvbm8sIFNQIiwiMiI6IlNhbXN1IE5hc3RhaW4sIFNQIiwiMyI6IlNvaW1hbiwgU1NUIiwiNCI6IkhBUlRBTlRJLCBTLlAuIiwiNSI6IlNhcnBhbiwgU3AiLCI2IjoiUFVSV08gWVVMSUFOVE8sIFMuUC4iLCI3IjoiRGlhbiBBbmdncmFlbmkgU2V0eWFuaW5ncnVtLCBTLlAuIiwiOCI6IkFLSE1BRCBCSVNSSSwgUy5QLiIsIjkiOiJSaXpraSBQcmF0YW1hIFcuIFAuIiwiMTAiOiJNVUhBTU1BRCBTQVVRSSBBTCBCQU5BIiwiMTEiOiJHQVRPVCBCVURJIFNBTlRPU08iLCIxMiI6IlNSSSBBR1VTIElOREFSWUFOSSwgUy5IdXQuIiwiMTMiOiJNVUpJWU9OTywgUy5QLiIsIjE2IjoiSU1BRCBBUUlMIFJBQkJBTkkiLCIxNyI6IkRVTCBST0tJTSwgUy5QLiIsIjE4IjoiTlVSJ0FJU1lBSCwgUy5QLiIsIjE5IjoiTmFsaSwgU1AiLCIyNCI6IlVtaSBDaG9tc2F0dXIgUiIsIjEwMDEiOiJTT0ZZQU4gU1VIQVJESU9OTywgU1AifQ=='), true);
if (!is_array($rows) || count($rows) !== 82) {
    fail('Data target yang dikirim tidak valid (harus 82 baris).');
}
if (!is_array($localNames) || count($localNames) !== 19) {
    fail('Daftar penyuluh yang dikirim tidak valid (harus 19 nama).');
}

// Komoditas -> id jenis_produk di server.
$produkMap = [
    'log' => 44,
    'hmt' => 45,
    'agro' => 46,
    'bibit' => 47,
    'baglog' => 8,
    'jamur' => 9,
    'olahan' => 48,
    'hias' => 7,
    'pupuk' => 24,
    'buah' => 49,
    'wisata' => 50,
    'bambu' => 52,
    'ternak' => 51,
    'padi' => 53,
    'madu' => 54,
];

// Produk kategori yang dibuat bila belum ada: id => [kategori_id, nama].
$newCategories = [
    27 => 'HMT',
    28 => 'Pembibitan Mangrove',
    29 => 'Padi',
];
$newProducts = [
    44 => [5, 'Hasil Hutan Kayu'],
    45 => [27, 'HMT'],
    46 => [2, 'Tanaman Pangan Hasil Agroforestry'],
    47 => [28, 'Pembibitan Mangrove'],
    48 => [8, 'Jamur'],
    49 => [4, 'Buah-Buahan Dan Biji-Bijian'],
    50 => [14, 'Wisata Alam'],
    51 => [12, 'Hasil Wana Ternak (Silvopastura)'],
    52 => [3, 'Rotan, Sagu, Nipah, Aren, Bambu'],
    53 => [29, 'Padi'],
    54 => [9, 'Lebah Madu'],
];

// --- Cek skema tabel target_nte ---
$cols = [];
$res = $db->query('SHOW COLUMNS FROM target_nte');
if (!$res) {
    fail('Tabel target_nte tidak dapat dibaca: ' . $db->error);
}
while ($c = $res->fetch_assoc()) {
    $cols[] = $c['Field'];
}
foreach (['penyuluh_id', 'jenis_produk_id', 'tahun', 'target_nte', 'target_jumlah_produksi', 'satuan_produksi'] as $need) {
    if (!in_array($need, $cols, true)) {
        fail("Kolom '$need' tidak ada di target_nte server.");
    }
}

// --- Cocokkan penyuluh lokal ke penyuluh server (berdasarkan nama) ---
function norm_nama(string $s): string {
    return preg_replace('/[^a-z0-9]+/', '', strtolower(trim($s)));
}

function nama_mirip(string $a, string $b): int {
    if ($a === '' || $b === '') {
        return 0;
    }
    if ($a === $b) {
        return 2;
    }
    if ((strlen($a) >= 10 && strpos($a, $b) === 0) || (strlen($b) >= 10 && strpos($b, $a) === 0)) {
        return 1;
    }
    similar_text($a, $b, $pct);
    return $pct >= 88 ? 1 : 0;
}

$serverAll = [];
$serverById = [];
$res = $db->query('SELECT p.id, p.nama_penyuluh,
        (SELECT COUNT(*) FROM data_nte d WHERE d.penyuluh_id = p.id) AS trx,
        (SELECT COALESCE(SUM(d.nte_kth), 0) FROM data_nte d WHERE d.penyuluh_id = p.id) AS nte
    FROM penyuluh p');
if (!$res) {
    fail('Tabel penyuluh tidak dapat dibaca: ' . $db->error);
}
while ($r = $res->fetch_assoc()) {
    $serverAll[] = $r;
    $serverById[(int) $r['id']] = $r;
}

$mapping = [];
$deleteIds = [];
$notes = [];
$unresolved = [];

foreach ($localNames as $lp => $namaLokal) {
    $lp = (int) $lp;
    $n = norm_nama($namaLokal);
    $cands = [];
    foreach ($serverAll as $s) {
        $score = nama_mirip($n, norm_nama($s['nama_penyuluh']));
        if ($score > 0) {
            $cands[] = ['row' => $s, 'score' => $score];
        }
    }
    if (!$cands) {
        $unresolved[] = "$namaLokal (id lokal $lp)";
        continue;
    }

    usort($cands, static function ($a, $b) {
        if ($a['score'] !== $b['score']) {
            return $b['score'] <=> $a['score'];
        }
        if ((int) $a['row']['trx'] !== (int) $b['row']['trx']) {
            return (int) $b['row']['trx'] <=> (int) $a['row']['trx'];
        }
        if ((float) $a['row']['nte'] !== (float) $b['row']['nte']) {
            return (float) $b['row']['nte'] <=> (float) $a['row']['nte'];
        }
        return (int) $a['row']['id'] <=> (int) $b['row']['id'];
    });

    $chosen = null;
    foreach ($cands as $c) {
        $cid = (int) $c['row']['id'];
        if (in_array($cid, $mapping, true)) {
            continue;
        }
        $chosen = $c['row'];
        break;
    }
    if ($chosen === null) {
        $unresolved[] = "$namaLokal (id lokal $lp) - semua kandidat sudah dipakai penyuluh lain";
        continue;
    }

    $chosenId = (int) $chosen['id'];
    $mapping[$lp] = $chosenId;
    foreach ($cands as $c) {
        $deleteIds[(int) $c['row']['id']] = true;
    }
    $deleteIds[$chosenId] = true;

    $keterangan = "lokal #$lp $namaLokal -> server #$chosenId {$chosen['nama_penyuluh']}";
    if ($chosenId !== $lp) {
        if (isset($serverById[$lp])) {
            $keterangan .= " [id lokal #$lp di server milik {$serverById[$lp]['nama_penyuluh']}]";
        } else {
            $keterangan .= ' [id lokal tidak ada di server]';
        }
    }
    if (count($cands) > 1) {
        $keterangan .= ' (' . count($cands) . ' kandidat nama; target 2026 semua kandidat dibersihkan)';
    }
    $notes[] = $keterangan;
}

if ($unresolved) {
    fail("Penyuluh berikut tidak dapat dicocokkan di server:\n  - " . implode("\n  - ", $unresolved) . "\nImpor dibatalkan, tidak ada perubahan.");
}

echo "Pemetaan penyuluh (server memakai id berbeda):\n";
foreach ($notes as $n) {
    echo "  $n\n";
}
echo "\n";

// --- Backup data server sebelum diubah ---
$backupDir = 'C:\laragon\backups';
if (!is_dir($backupDir) && !@mkdir($backupDir, 0777, true) && !is_dir($backupDir)) {
    fail("Folder backup tidak bisa dibuat: $backupDir");
}
$backupFile = $backupDir . DIRECTORY_SEPARATOR . 'server_target_2026_before_import_' . date('Ymd_His') . '.sql';
$fp = fopen($backupFile, 'w');
if (!$fp) {
    fail("File backup tidak bisa ditulis: $backupFile");
}
fwrite($fp, "-- Backup server sebelum impor target 2026, dibuat " . date('Y-m-d H:i:s') . "\n");
fwrite($fp, 'USE `' . DB_NAME . "`;\n\n");

$dumpTable = static function (mysqli $db, string $table, $fp, string $where = ''): int {
    $res = $db->query('SELECT * FROM `' . $table . '`' . ($where !== '' ? ' WHERE ' . $where : ''));
    $n = 0;
    if (!$res) {
        return 0;
    }
    while ($r = $res->fetch_assoc()) {
        $vals = [];
        foreach ($r as $v) {
            $vals[] = $v === null ? 'NULL' : "'" . $db->real_escape_string((string) $v) . "'";
        }
        fwrite($fp, 'INSERT INTO `' . $table . '` (`' . implode('`,`', array_keys($r)) . '`) VALUES (' . implode(',', $vals) . ");\n");
        $n++;
    }
    return $n;
};

$nTarget = $dumpTable($db, 'target_nte', $fp, 'tahun=2026');
$nKategori = $dumpTable($db, 'kategori_produk', $fp);
$nProduk = $dumpTable($db, 'jenis_produk', $fp);
fclose($fp);
echo "Backup: $nTarget target 2026, $nKategori kategori, $nProduk jenis produk -> $backupFile\n";

// --- Tambah produk/kategori yang belum ada + ganti target 2026 ---
$db->begin_transaction();
try {
    foreach ($newCategories as $cid => $nama) {
        $res = $db->query('SELECT id FROM kategori_produk WHERE id=' . (int) $cid);
        if ($res && $res->num_rows > 0) {
            continue;
        }
        $stmt = $db->prepare('INSERT INTO kategori_produk (id, nama_kategori) VALUES (?, ?)');
        $cid = (int) $cid;
        $stmt->bind_param('is', $cid, $nama);
        if (!$stmt->execute()) {
            throw new RuntimeException("Gagal menambah kategori #$cid: " . $stmt->error);
        }
        $stmt->close();
        echo "  + kategori #$cid $nama\n";
    }

    foreach ($newProducts as $pid => $spec) {
        $pid = (int) $pid;
        [$catId, $nama] = $spec;
        $res = $db->query('SELECT id, nama_produk FROM jenis_produk WHERE id=' . $pid);
        if ($res && ($rowP = $res->fetch_assoc())) {
            if (norm_nama($rowP['nama_produk']) !== norm_nama($nama)) {
                throw new RuntimeException("id produk #$pid di server sudah dipakai '{$rowP['nama_produk']}', bukan '$nama'.");
            }
            continue;
        }
        $stmt = $db->prepare('INSERT INTO jenis_produk (id, nama_produk, kategori_id) VALUES (?, ?, ?)');
        $stmt->bind_param('isi', $pid, $nama, $catId);
        if (!$stmt->execute()) {
            throw new RuntimeException("Gagal menambah produk #$pid: " . $stmt->error);
        }
        $stmt->close();
        echo "  + produk #$pid $nama (kategori #$catId)\n";
    }

    // Pastikan semua produk yang dipakai ada.
    $used = array_values(array_unique(array_values($produkMap)));
    $found = [];
    $res = $db->query('SELECT id FROM jenis_produk WHERE id IN (' . implode(',', $used) . ')');
    while ($r = $res->fetch_assoc()) {
        $found[] = (int) $r['id'];
    }
    $missing = array_diff($used, $found);
    if ($missing) {
        throw new RuntimeException('jenis_produk tidak ditemukan setelah penambahan: id ' . implode(', ', $missing));
    }

    $delIds = array_keys($deleteIds);
    if (!$db->query('DELETE FROM target_nte WHERE tahun = 2026 AND penyuluh_id IN (' . implode(',', $delIds) . ')')) {
        throw new RuntimeException('DELETE gagal: ' . $db->error);
    }
    $deleted = $db->affected_rows;

    $stmt = $db->prepare('INSERT INTO target_nte (penyuluh_id, jenis_produk_id, tahun, target_nte, target_jumlah_produksi, satuan_produksi) VALUES (?, ?, 2026, ?, ?, ?)');
    if (!$stmt) {
        throw new RuntimeException('Prepare gagal: ' . $db->error);
    }
    $inserted = 0;
    foreach ($rows as $r) {
        $kom = (string) $r['komoditas'];
        if (!isset($produkMap[$kom])) {
            throw new RuntimeException("Komoditas tidak dikenal: '$kom'.");
        }
        $pid = $mapping[(int) $r['penyuluh_id']];
        $jid = $produkMap[$kom];
        $nte = (float) $r['target_nte'];
        $vol = (float) $r['target_jumlah_produksi'];
        $sat = (string) $r['satuan_produksi'];
        $stmt->bind_param('iidss', $pid, $jid, $nte, $vol, $sat);
        if (!$stmt->execute()) {
            throw new RuntimeException("INSERT penyuluh $pid / produk $jid gagal: " . $stmt->error);
        }
        $inserted++;
    }
    $stmt->close();
    $db->commit();
    echo "OK: $deleted baris lama dihapus, $inserted baris baru dimasukkan (database " . DB_NAME . ").\n";
} catch (Throwable $e) {
    $db->rollback();
    fail('ROLLBACK, tidak ada perubahan: ' . $e->getMessage());
}

// --- Verifikasi ---
echo "\nVerifikasi target 2026 di server:\n";
$res = $db->query('SELECT COUNT(*) AS jml, COALESCE(SUM(target_nte),0) AS total FROM target_nte WHERE tahun=2026');
$r = $res->fetch_assoc();
echo '  Total baris : ' . $r['jml'] . "\n";
echo '  Total Rupiah: Rp ' . number_format((float) $r['total'], 2, ',', '.') . "\n";

$res = $db->query('SELECT t.penyuluh_id, p.nama_penyuluh, COUNT(*) AS jml, SUM(t.target_nte) AS total
    FROM target_nte t JOIN penyuluh p ON t.penyuluh_id = p.id
    WHERE t.tahun = 2026 GROUP BY t.penyuluh_id ORDER BY t.penyuluh_id');
while ($r = $res->fetch_assoc()) {
    echo '  #' . $r['penyuluh_id'] . ' ' . $r['nama_penyuluh'] . ' : ' . $r['jml'] . ' baris, Rp ' . number_format((float) $r['total'], 0, ',', '.') . "\n";
}
echo "\nSelesai. Prawoto tetap dilewati (tidak ada di master server).\n";
