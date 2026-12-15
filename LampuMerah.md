# Mode Simulasi Lampu Lalu Lintas

**Akses web:** [https://pirapieuy.github.io/LampuMerah/](https://pirapieuy.github.io/LampuMerah/)

Halaman simulasi menyediakan dua mode tampilan. Keduanya menggunakan pengaturan lampu yang sama; pilihan mode hanya memengaruhi tampilan kendaraan di browser.

## Mode 1 — Dengan mobil

Mode ini menampilkan kendaraan yang bergerak dari empat arah. Kendaraan mengikuti lampu lalu lintas: saat lampu merah kendaraan berhenti di garis henti, dan saat lampu hijau kendaraan bergerak melewati persimpangan. Jumlah kendaraan per arah dan totalnya berasal dari data simulasi PHP.

## Mode 2 — Tanpa mobil

Mode ini menyembunyikan seluruh kendaraan di panggung. Animasi lampu, urutan fase, penghitung waktu, dan informasi lajur tetap ditampilkan. Simulasi PHP di latar belakang tetap berjalan; mode ini tidak mengubah aturan lampu atau menghentikan pembentukan kendaraan pada server. Pilihan mode tersimpan di `localStorage` browser sebagai `traffic-mode`.

## Algoritma pengaturan lampu yang digunakan

Saat ini proyek **belum menggunakan fuzzy logic**. Lampu menggunakan siklus waktu tetap (finite phase schedule): arah `E`, `S`, `W`, dan `N` mendapat giliran secara berurutan, masing-masing 8 detik hijau lalu 3 detik kuning. Arah lain tetap merah. Setelah satu arah selesai, urutan berlanjut ke arah berikutnya. Konfigurasi durasi ada di `src/config.php`, sedangkan perhitungan fasenya berada di `src/TrafficLight.php`.

Berikut contoh implementasi fuzzy logic sederhana untuk memilih durasi hijau berdasarkan jumlah kendaraan yang menunggu. Kode ini adalah **contoh pengembangan**, bukan kode yang sedang dipanggil aplikasi. Fungsi keanggotaan berbentuk segitiga dan aturan inferensinya:

1. Antrean rendah menghasilkan durasi hijau pendek.
2. Antrean sedang menghasilkan durasi hijau sedang.
3. Antrean tinggi menghasilkan durasi hijau panjang.

```php
<?php

/** Nilai keanggotaan segitiga pada rentang [0, 1]. */
function triangularMembership(float $x, float $left, float $peak, float $right): float
{
    if ($x <= $left || $x >= $right) {
        return 0.0;
    }

    if ($x === $peak) {
        return 1.0;
    }

    return $x < $peak
        ? ($x - $left) / ($peak - $left)
        : ($right - $x) / ($right - $peak);
}

/**
 * Contoh fuzzy inference dengan defuzzifikasi rata-rata berbobot.
 * Mengembalikan durasi hijau antara 8 dan 30 detik.
 */
function fuzzyGreenDuration(int $waitingCars): float
{
    $cars = max(0, min(20, $waitingCars));

    $low    = triangularMembership((float) $cars, 0.0, 0.0, 10.0);
    $medium = triangularMembership((float) $cars, 3.0, 10.0, 17.0);
    $high   = triangularMembership((float) $cars, 10.0, 20.0, 20.0);

    // Konsekuen aturan: antrean rendah, sedang, dan tinggi.
    $shortGreen  = 8.0;
    $mediumGreen = 18.0;
    $longGreen   = 30.0;

    $weight = $low + $medium + $high;
    if ($weight === 0.0) {
        return $shortGreen;
    }

    $duration = (
        ($low * $shortGreen)
        + ($medium * $mediumGreen)
        + ($high * $longGreen)
    ) / $weight;

    return max($shortGreen, min($longGreen, $duration));
}
```

Untuk mengintegrasikan contoh tersebut ke simulasi, data jumlah kendaraan menunggu per arah perlu dipakai untuk menghitung durasi hijau fase berikutnya. Jadwal di `TrafficLight` juga perlu diubah agar mendukung durasi fase yang dinamis. Selama perubahan integrasi itu belum dilakukan, aplikasi tetap memakai siklus waktu tetap yang dijelaskan di atas.
