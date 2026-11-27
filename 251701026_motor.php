<?php
declare(strict_types=1);

function adim(array $s, string $a): array {
    if ($s['bitti']) {
        return $s;
    }

    $x = $s['no'] % 10;
    $y = intdiv($s['no'], 10) % 10;

    // 1. TEDARİK HAMLESİ ('T-urun-adet')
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

    // 2. GÜNÜ KAPATMA HAMLESİ ('G')
    if ($a === 'G') {
        if ($s['gunluk_musteri'] < 5) {
            return $s;
        }

        $gider = 41 + (10 * $s['gun']);
        $s['kasa'] -= $gider;

        if ($s['gunluk_ret'] >= 3) {
            $s['memnuniyet'] -= 5;
        }

        foreach (['tost', 'hamburger'] as $yiyecek) {
            if ($s['urunler'][$yiyecek]['stok'] > 1) {
                $s['urunler'][$yiyecek]['stok'] = intdiv($s['urunler'][$yiyecek]['stok'], 2);
            }
        }

        $s['log'][] = "🌙 Gün {$s['gun']} kapandı";

        $s['gunluk_musteri'] = 0;
        $s['gunluk_ret'] = 0;
        $s['yogunluk'] = false;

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

    // 3. MÜŞTERİ HAMLESİ ('M')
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

        $sicakUrunler = ['tost', 'hamburger', 'kahve', 'cay'];
        $elektrikEngeli = ($s['elektrik'] > 0 && in_array($urunKey, $sicakUrunler, true));

        if ($urun['stok'] <= 0 || $elektrikEngeli || $m['butce'] < $odenecek) {
            $s['seri'] = 0;
            $s['gunluk_ret']++;
            $s['ret_sayac'][$urunKey]++;
            $s['memnuniyet'] -= 3;

            $s['log'][] = "👤 {$m['ad']} ({$m['tip']}, bütçe {$m['butce']} TL) {$urun['ad']} istiyor → Satış yok";

            if ($s['ret_sayac'][$urunKey] >= 3) {
                $urun['fiyat'] = max(5, $urun['fiyat'] - 10);
                $s['ret_sayac'][$urunKey] = 0;
            }
        } else {
            $urun['stok']--;
            $s['kasa'] += $odenecek;
            $s['seri']++;
            $s['ret_sayac'][$urunKey] = 0;

            $s['log'][] = "👤 {$m['ad']} ({$m['tip']}, bütçe {$m['butce']} TL) {$urun['ad']} istiyor → Satış: 1 adet";

            if ($urun['stok'] <= 3 && !$s['zam'][$urunKey]) {
                $urun['fiyat'] += 5;
                $s['zam'][$urunKey] = true;
            }
        }
    }

    return $s;
}
