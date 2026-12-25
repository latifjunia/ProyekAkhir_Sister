# Projek Akhir Sistem Terdistribusi
## RESTful API Berbasis JSON - API Film

### 1. Deskripsi

API Film merupakan aplikasi RESTful API berbasis PHP Native dan MySQL.
Aplikasi menyediakan layanan pengelolaan data film melalui komunikasi
HTTP dengan format JSON.

Aplikasi memisahkan layanan backend dari antarmuka pengguna sehingga
dapat diakses oleh berbagai client, seperti Postman, PHP cURL, dan
aplikasi berbasis JavaScript.

### 2. Teknologi

- PHP 8+
- MySQL
- PDO
- JSON
- RESTful API
- JWT HS256
- API Key
- PHP cURL
- Postman Desktop

### 3. Struktur Folder

```text
api-film/
├── client/
│   ├── index.html
│   └── test_client.php
├── database/
│   └── film.sql
├── server/
│   ├── .htaccess
│   ├── config.php
│   ├── koneksi.php
│   ├── jwt.php
│   ├── fungsi.php
│   ├── index.php
│   └── router.php
├── .env.example
└── README.md
```

### 4. Instalasi

1. Jalankan Apache dan MySQL melalui Laragon.
2. Buat database dengan menjalankan file `database/film.sql`.
3. Atur environment variable database, API Key, dan JWT Secret.
4. Pastikan ekstensi PDO MySQL dan cURL aktif.
5. Jalankan server PHP dari folder server.

```bash
cd server
php -S 127.0.0.1:8000 router.php
```

### 5. Base URL

```text
http://127.0.0.1:8000/api/v1
```

### 6. Keamanan

Setiap request API harus menyertakan header:

```text
X-API-Key: API_KEY
```

Endpoint yang memerlukan autentikasi pengguna juga harus
menyertakan:

```text
Authorization: Bearer ACCESS_TOKEN
```

Role admin diperlukan untuk menambah, mengubah, dan menghapus film.

### 7. Endpoint

| Method | Endpoint | Keterangan |
|---|---|---|
| POST | /register | Registrasi |
| POST | /login | Login |
| POST | /refresh | Refresh token |
| POST | /logout | Logout |
| GET | /me | Profil |
| PUT | /me/password | Ubah password |
| GET | /films | Daftar film |
| GET | /films/{id} | Detail film |
| POST | /films | Tambah film |
| PUT | /films/{id} | Ubah film |
| DELETE | /films/{id} | Hapus film |
| GET | /logs | Log API |

### 8. Format Request

Contoh menambahkan film:

```json
{
  "kode_film": "FLM010",
  "judul": "Film Pengujian",
  "genre": "Drama",
  "durasi_menit": 120,
  "rating": 8.5
}
```

### 9. Pengujian

Pengujian dilakukan menggunakan:

- Postman Desktop.
- PHP cURL melalui `client/test_client.php`.
- Pengujian database MySQL.
- Pengujian kegagalan koneksi dan timeout.

### 10. Audit dan Log

Tabel `log_api` digunakan untuk mencatat request API.
Tabel `audit_log` digunakan untuk mencatat aktivitas perubahan
data, identitas pelaku, hasil, dan ringkasan aktivitas.

### 11. Catatan Produksi

Untuk lingkungan produksi:

- Gunakan HTTPS.
- Simpan secret di environment server.
- Batasi CORS sesuai domain yang diizinkan.
- Gunakan Apache/Nginx dan PHP-FPM.
- Terapkan timeout dan batas ukuran request.
- Lindungi endpoint administrasi.
- Jangan menyimpan kredensial di source code.
