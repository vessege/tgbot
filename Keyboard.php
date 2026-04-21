<?php

class Keyboard
{
    /**
     * Asosiy menyu
     */
    public static function mainMenu(bool $isAdmin = false): array
    {
        $keyboard = [
            [['text' => '🔍 Kod orqali qidiruv']],
            [
                ['text' => '🎬 Anime Qidiruv'],
                ['text' => '📋 Ro\'yxat'],
            ],
            [
                ['text' => '📢 Reklama'],
                ['text' => '📖 Qo\'llanma'],
            ],
        ];

        if ($isAdmin) {
            $keyboard[] = [['text' => '🔐 Admin Panel']];
        }

        return [
            'keyboard'        => $keyboard,
            'resize_keyboard' => true,
        ];
    }

    /**
     * Qism tugmalari — har qatorda 5 ta
     */
    public static function episodes(int $filmId, int $seasonId, array $episodes, int $currentEp): array
    {
        $buttons = [];
        $row     = [];

        foreach ($episodes as $ep) {
            $num   = (int)$ep['episode_number'];
            $label = ($currentEp > 0 && $num === $currentEp) ? "▶️$num" : (string)$num;
            $row[] = ['text' => $label, 'callback_data' => "ep:{$seasonId}:{$num}"];

            if (count($row) === 5) {
                $buttons[] = $row;
                $row = [];
            }
        }
        if (!empty($row)) $buttons[] = $row;

        $nav = [];
        if ($currentEp > 1) {
            $nav[] = ['text' => '⬅️ Oldingi', 'callback_data' => "ep:{$seasonId}:" . ($currentEp - 1)];
        }
        $nav[] = ['text' => '❌ Yopish', 'callback_data' => 'close'];
        if ($currentEp > 0 && $currentEp < count($episodes)) {
            $nav[] = ['text' => 'Keyingi ➡️', 'callback_data' => "ep:{$seasonId}:" . ($currentEp + 1)];
        }
        $buttons[] = $nav;

        return ['inline_keyboard' => $buttons];
    }

    /**
     * Film qidiruv natijalari
     */
    public static function filmResults(array $films): array
    {
        $buttons = [];
        foreach ($films as $film) {
            $buttons[] = [[
                'text'          => "🎬 " . htmlspecialchars($film['name']),
                'callback_data' => "film:{$film['id']}"
            ]];
        }
        return ['inline_keyboard' => $buttons];
    }

    /**
     * Admin panel
     */
    public static function adminPanel(): array
    {
        return ['inline_keyboard' => [
            [['text' => '📊 Statistika',       'callback_data' => 'admin:stats']],
            [['text' => '📋 Filmlar ro\'yxati', 'callback_data' => 'admin:films']],
            [['text' => '🗑 Film o\'chirish',   'callback_data' => 'admin:delete']],
            [['text' => '📢 Xabar yuborish',    'callback_data' => 'admin:broadcast']],
            [['text' => '💾 Backup olish',      'callback_data' => 'admin:backup']],
        ]];
    }
}
