<?php

class CaptionParser
{
    public static function parse(string $caption): array
    {
        if (empty(trim($caption))) return [null, 1, 1];

        $lines      = array_values(array_filter(array_map('trim', explode("\n", $caption))));
        $filmName   = null;
        $seasonNum  = 1;
        $episodeNum = 1;

        foreach ($lines as $line) {
            $clean = self::cleanText($line);

            // Mavsum (Sezon, Sezoni, Mavsum, Fasl, Season)
            if (preg_match('/(?:sezon\w*|mavsum\w*|fasl\w*|season)\s*[:\-]?\s*(\d+)/ui', $clean, $m)) {
                $seasonNum = (int)$m[1];
            }
            // Qism (Qism, Qismi, Qismlar, Episode, Ep)
            if (preg_match('/(\d+)\s*[-]?\s*(?:qism\w*|episode|ep\b)/ui', $clean, $m)) {
                $episodeNum = (int)$m[1];
            } elseif (preg_match('/(?:qism\w*|episode|ep)\s*[:\-\[]?\s*(\d+)/ui', $clean, $m)) {
                $episodeNum = (int)$m[1];
            }

            // Film nomi
            if (!$filmName) {
                $name = self::extractName($clean);
                if ($name) $filmName = $name;
            }
        }

        return [$filmName, $seasonNum, $episodeNum];
    }

    /**
     * Faqat xavfsiz belgilarni qoldirish
     * Lotin + Kirill + raqam + asosiy belgilar
     */
    public static function cleanText(string $text): string
    {
        // Avval bytes bo'yicha filtr — faqat ASCII va Kirill UTF8 (2 baytli E0-EF diapazoni)
        // Barcha boshqa multi-byte belgilarni bo'sh joyga almashtirish
        $result = '';
        $len = strlen($text);
        $i = 0;
        while ($i < $len) {
            $byte = ord($text[$i]);
            if ($byte < 0x80) {
                // ASCII
                $result .= $text[$i];
                $i++;
            } elseif ($byte >= 0xD0 && $byte <= 0xD1 && $i + 1 < $len) {
                // Kirill (2 bayt: D0-D1 xx)
                $result .= $text[$i] . $text[$i+1];
                $i += 2;
            } elseif ($byte >= 0xC2 && $byte < 0xD0 && $i + 1 < $len) {
                // Boshqa 2-baytli — o'tkazib yuborish
                $i += 2;
            } elseif ($byte >= 0xE0 && $byte < 0xF0 && $i + 2 < $len) {
                // 3-baytli (emoji, maxsus) — o'tkazib yuborish
                $i += 3;
            } elseif ($byte >= 0xF0 && $i + 3 < $len) {
                // 4-baytli — o'tkazib yuborish
                $i += 4;
            } else {
                $i++;
            }
        }
        $result = preg_replace('/\s+/', ' ', $result);
        return trim($result);
    }

    private static function extractName(string $line): ?string
    {
        // Kanal, texnik qatorlarni o'tkazib yuborish
        if (preg_match('/@\w+|Kanal\s*:|Ovoz|Hashtag|Janr|Dublyaj|Sifat|MB|GB|\d{3,4}p/ui', $line)) {
            return null;
        }

        // "Anime: Yozakura oilasi" => "Yozakura oilasi"
        if (preg_match('/(?:Anime|Film|Serial|Kino)\s*:\s*(.+)/ui', $line, $m)) {
            return self::cleanName($m[1]);
        }

        // "Gachiakuta [21-qism]" => "Gachiakuta"
        $name = preg_replace('/\[?\d+[-\s]*(qism|episode|ep|mavsum|sezon)[^\]]*\]?/ui', '', $line);
        $name = self::cleanName($name);

        if (mb_strlen($name) >= 2 && !preg_match('/^\d+$/', $name)) {
            return $name;
        }

        return null;
    }

    public static function cleanName(string $text): string
    {
        $text = preg_replace('/[-_:;|]+/', ' ', $text);
        $text = preg_replace('/\s+/', ' ', $text);
        return trim($text);
    }
}
