<?php
declare(strict_types=1);

function adim(array $s, string $a): array {
    if ($s['bitti']) {
        return $s;
    }

    $x = $s['no'] % 10;              // 701026 -> 6
    $y = intdiv($s['no'], 10) % 10;  // 701026 -> 2

    // ==========================================
    // 1. TEDARİK HAMLESİ ('T-urun-adet')
    // ==========================================
    if (str_starts_with($a, 'T-')) {
        $parcalar = explode('-', $a);
        $urunKey = $parcalar[1];
        $adet = (int)$parcalar[2];

        if (!isset($s['urunler'][$urunKey]) || $adet <= 0) {
            return $s;
        }

        $birimMaliyet = $s['urunler'][$urunKey]['fiyat'] * 2;
        $toplamMaliyet = $birimMaliyet * $adet;

        if ($s['kasa'] < $toplamMaliyet) {
            $s['log'][] = "⚠️ Yetersiz bakiye: {$s['urunler'][$urunKey]['ad']} tedarik edilemedi";
            return $s;
        }

        $s['kasa'] -= $toplamMaliyet;
        $s['urunler'][$urunKey]['stok'] += $adet;
        $s['log'][] = "🚚 {$s['urunler'][$urunKey]['ad']} tedarik: {$adet} adet";
        return $s;
    }

    // ==========================================
    // 2. GÜNÜ KAPATMA HAMLESİ ('G')
    // ==========================================
    if ($a === 'G') {
        if ($s['gunluk_musteri'] < 5) {
            return $s;
        }

        // Günlük kira/gider
        $gider = 41 + (10 * $s['gun']);
        $s['kasa'] -= $gider;

        // Günlük ret cezası (3 ve üzeri ret varsa -5 memnuniyet)
        if ($s['gunluk_ret'] >= 3) {
            $s['memnuniyet'] -= 5;
        }

        // Yiyeceklerde gün sonu fire/bozulma
        foreach (['tost', 'hamburger'] as $yiyecek) {
            if ($s['urunler'][$yiyecek]['stok'] > 1) {
                $s['urunler'][$yiyecek]['stok'] = intdiv($s['urunler'][$yiyecek]['stok'], 2);
            }
        }

        $s['log'][] = "🌙 Gün {$s['gun']} kapandı";

        // Gün sonu sayaç sıfırlamaları
        $s['gunluk_musteri'] = 0;
        $s['gunluk_ret'] = 0;
        $s['yogunluk'] = false;

        // Oyun bitiş ve kazanma kontrolü
        if ($s['gun'] >= 5 || $s['kasa'] <= 0 || $s['memnuniyet'] <= 0) {
            if ($s['gun'] >= 5) {
                $s['memnuniyet'] -= 1;
            }
            $s['bitti'] = true;
            if ($s['kasa'] >= 1000 && $s['memnuniyet'] >= 50) {
                $s['kazandi'] = true;
            }
        } else {
            $s['gun']++;
        }

        return $s;
    }

    // ==========================================
    // 3. MÜŞTERİ HAMLESİ ('M')
    // ==========================================
    if ($a === 'M') {
        if ($s['gunluk_musteri'] >= 5) {
            return $s;
        }

        $s['musteri_sira']++;
        $s['gunluk_musteri']++;
        $sira = $s['musteri_sira'];

        $m = musteri($s['no'], $sira);
        $urunKey = $m['urun'];
        $urun = &$s['urunler'][$urunKey];

        // İndirim oranları (Öğle yoğunluğunda indirim uygulanmaz)
        $indirim = 0.0;
        if (!$s['yogunluk']) {
            if ($m['tip'] === 'Burslu Öğrenci') {
                $indirim = 0.40;
            } elseif ($m['tip'] === 'Öğrenci') {
                $indirim = 0.25;
            } elseif ($m['tip'] === 'Akademisyen') {
                $indirim = 0.10;
            }
        }

        $fiyat = $s['yogunluk'] ? (int)round($urun['fiyat'] * 1.6) : $urun['fiyat'];
        $odenecek = (int)round($fiyat * (1 - $indirim));

        // Satış engel kontrolleri: stok, elektrik kesintisi, bütçe
        $sicakUrunler = ['tost', 'hamburger', 'kahve', 'cay'];
        $elektrikEngeli = ($s['elektrik'] > 0 && in_array($urunKey, $sicakUrunler, true));

        if ($urun['stok'] <= 0 || $elektrikEngeli || $m['butce'] < $odenecek) {
            // SATIŞ YOK (RET)
            $s['seri'] = 0;
            $s['gunluk_ret']++;
            $s['ret_sayac'][$urunKey]++;
            $s['memnuniyet'] -= 3;

            $s['log'][] = "👤 {$m['ad']} ({$m['tip']}, bütçe {$m['butce']} TL) {$urun['ad']} istiyor → Satış yok";

            // Üst üste 3 ret olursa fiyatta -10 TL indirim
            if ($s['ret_sayac'][$urunKey] >= 3) {
                $urun['fiyat'] = max(5, $urun['fiyat'] - 10);
                $s['ret_sayac'][$urunKey] = 0;
            }
        } else {
            // SATIŞ BAŞARILI
            $urun['stok']--;
            $s['kasa'] += $odenecek;
            $s['seri']++;
            $s['ret_sayac'][$urunKey] = 0;

            $s['log'][] = "👤 {$m['ad']} ({$m['tip']}, bütçe {$m['butce']} TL) {$urun['ad']} istiyor → Satış: 1 adet";

            // Stok azaldığında (<= 3) +5 TL zam
            if ($urun['stok'] <= 3 && !$s['zam'][$urunKey]) {
                $urun['fiyat'] += 5;
                $s['zam'][$urunKey] = true;
            }
        }

        // Yoğunluk ve elektrik kesintisi sayaçlarını güncelle
        $s['yogunluk'] = false;
        if ($s['elektrik'] > 0) {
            $s['elektrik']--;
        }

        // Müşteri sonrası OLAY kontrolü
        $olayTipi = olay($s['no'], $sira);
        if ($olayTipi === 'elektrik') {
            $s['elektrik'] = 1;
            $s['log'][] = "⚡ Elektrik kesintisi";
        } elseif ($olayTipi === 'yogunluk') {
            $s['yogunluk'] = true;
            $s['log'][] = "👥 Öğle yoğunluğu";
        } elseif ($olayTipi === 'tedarik') {
            // En yüksek stoklu üründen 2 adet düşür
            $enCokKey = array_key_first($s['urunler']);
            foreach ($s['urunler'] as $k => $u) {
                if ($u['stok'] > $s['urunler'][$enCokKey]['stok']) {
                    $enCokKey = $k;
                }
            }
            $s['urunler'][$enCokKey]['stok'] = max(0, $s['urunler'][$enCokKey]['stok'] - 2);
            $s['log'][] = "📦 Tedarik sorunu";
        } elseif ($olayTipi === 'bahsis') {
            $s['kasa'] += 20;
            $s['memnuniyet'] = min(100, $s['memnuniyet'] + 2);
            $s['log'][] = "😊 Memnun müşteri";
        }

        // Anlık iflas veya memnuniyet sıfırlanması kontrolü
        if ($s['kasa'] <= 0 || $s['memnuniyet'] <= 0) {
            $s['bitti'] = true;
            $s['kazandi'] = false;
        }
    }

    return $s;
}
