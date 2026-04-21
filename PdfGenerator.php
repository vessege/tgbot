<?php

/**
 * Filmlar ro'yxatini PDF ga aylantirish
 * Tashqi kutubxonasiz — to'g'ri PDF yozish
 */
class PdfGenerator
{
    private array $films;
    private string $date;

    public function __construct(array $films)
    {
        $this->films = $films;
        $this->date  = date('d.m.Y H:i');
    }

    public function generate(string $outputPath): bool
    {
        // FPDF mavjudligini tekshirish, yo'q bo'lsa HTML->PDF fallback
        if (class_exists('FPDF')) {
            return $this->generateWithFPDF($outputPath);
        }
        return $this->generateHTML($outputPath);
    }

    /**
     * HTML fayl sifatida saqlash (PDF o'rniga)
     * Bot uni document sifatida yuboradi
     */
    public function generateHTML(string $outputPath): bool
    {
        $total = count($this->films);
        $rows  = '';

        foreach ($this->films as $i => $film) {
            $num   = $i + 1;
            $name  = htmlspecialchars($film['name'] ?? '');
            $genre = htmlspecialchars($film['genre'] ?? '-');
            $eps   = (int)($film['episode_count'] ?? 0);
            $views = (int)($film['views'] ?? 0);
            $bg    = ($i % 2 === 0) ? '#f0f0ff' : '#ffffff';

            $rows .= "<tr style='background:$bg'>
                <td style='text-align:center'>$num</td>
                <td><b>$name</b></td>
                <td style='color:#666'>$genre</td>
                <td style='text-align:center'>$eps qism</td>
                <td style='text-align:center'>👁 $views</td>
            </tr>";
        }

        $html = "<!DOCTYPE html>
<html lang='uz'>
<head>
<meta charset='UTF-8'>
<title>Animalar Ro'yxati</title>
<style>
  body { font-family: Arial, sans-serif; margin: 30px; color: #1a1a1a; background: #fff; }
  h1 { color: #6c63ff; text-align: center; margin-bottom: 4px; }
  .subtitle { text-align: center; color: #888; font-size: 13px; margin-bottom: 20px; }
  table { width: 100%; border-collapse: collapse; font-size: 13px; }
  th { background: #6c63ff; color: white; padding: 10px 8px; text-align: left; }
  td { padding: 8px; border-bottom: 1px solid #ddd; }
  .footer { text-align: center; color: #aaa; font-size: 11px; margin-top: 20px; }
</style>
</head>
<body>
<h1>🎬 Animalar Ro'yxati</h1>
<div class='subtitle'>Jami: <b>$total</b> ta anime &nbsp;|&nbsp; Sana: {$this->date}</div>
<table>
  <thead>
    <tr>
      <th style='width:40px'>#</th>
      <th>Anime nomi</th>
      <th>Janr</th>
      <th style='width:80px'>Qismlar</th>
      <th style='width:80px'>Ko'rishlar</th>
    </tr>
  </thead>
  <tbody>$rows</tbody>
</table>
<div class='footer'>Bot tomonidan avtomatik yaratildi</div>
</body>
</html>";

        return file_put_contents($outputPath, $html) !== false;
    }
}
