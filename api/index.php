<?php

/*
|--------------------------------------------------------------------------
| Entrypoint Vercel
|--------------------------------------------------------------------------
| Vercel menjalankan PHP sebagai serverless function dari folder api/.
| Semua request yang bukan file statis diteruskan ke Laravel (public/index.php).
| Folder yang bisa ditulis di Vercel hanya /tmp, jadi cache Laravel dipindah ke sana
| lewat environment variable di vercel.json.
*/

require __DIR__.'/../public/index.php';
