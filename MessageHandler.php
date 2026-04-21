<?php

class MessageHandler
{
    private SearchEngine $search;
    private VideoIndexer $indexer;
    private Broadcaster  $broadcaster;
    private BackupManager $backup;
    private PDO          $db;

    public function __construct()
    {
        $this->search      = new SearchEngine();
        $this->indexer     = new VideoIndexer();
        $this->broadcaster = new Broadcaster();
        $this->backup      = new BackupManager();
        $this->db          = Database::getInstance();
    }

    public function handle(array $update): void
    {
        if (isset($update['channel_post'])) {
            $this->handleChannelPost($update['channel_post']); return;
        }
        if (isset($update['callback_query'])) {
            $this->handleCallback($update['callback_query']); return;
        }
        if (isset($update['message'])) {
            $this->handleMessage($update['message']);
        }
    }

    // =============================================
    // Kanal xabari
    // =============================================
    private function handleChannelPost(array $post): void
    {
        if (empty($post['video'])) return;
        $ok = $this->indexer->index($post);
        botLog("Kanal video " . ($ok ? "✓" : "✗") . ": " . mb_substr($post['caption'] ?? '', 0, 50));
    }

    // =============================================
    // Foydalanuvchi xabari
    // =============================================
    private function handleMessage(array $msg): void
    {
        // Bot xabarlarini e'tiborsiz qoldirish
        if (!empty($msg['from']['is_bot'])) return;

        $chatId = $msg['chat']['id'];
        $userId = $msg['from']['id'] ?? 0;
        if (!$userId) return;

        // Foydalanuvchini saqlash
        $this->broadcaster->saveUser($msg['from']);

        $text = trim($msg['text'] ?? '');
        if (!$text) return;

        $state = $this->getState($userId);

        if ($state === 'waiting_search') {
            $this->clearState($userId);
            // Buyruq kelsa holatni bekor qil
            if (!str_starts_with($text, '/')) {
                $this->doSearch($chatId, $userId, $text);
                return;
            }
        }
        if ($state === 'waiting_id') {
            $this->clearState($userId);
            if (is_numeric($text)) {
                $this->showFilmEpisodes($chatId, null, (int)$text);
            } else {
                TelegramAPI::sendMessage($chatId, "❌ Faqat raqam kiriting.");
            }
            return;
        }
        if ($state === 'admin_delete') {
            $this->clearState($userId);
            if ($this->isAdmin($userId) && is_numeric($text)) {
                $this->deleteFilm($chatId, (int)$text);
            } else {
                TelegramAPI::sendMessage($chatId, "❌ Bekor qilindi.");
            }
            return;
        }
        if ($state === 'admin_broadcast') {
            $this->clearState($userId);
            if ($this->isAdmin($userId)) {
                $this->startBroadcast($chatId, $userId, $text);
            }
            return;
        }

        if (str_starts_with($text, '/')) {
            $this->handleCommand($chatId, $userId, $text);
            return;
        }

        match ($text) {
            '🔍 Kod orqali qidiruv'  => $this->askId($chatId, $userId),
            '🎬 Anime Qidiruv'        => $this->askSearch($chatId, $userId),
            '📋 Ro\'yxat'             => $this->sendFilmListPDF($chatId),
            '📢 Reklama'              => $this->sendAds($chatId),
            '📖 Qo\'llanma'           => $this->sendHelp($chatId),
            '🖼 Rasm Orqali Anime'    => TelegramAPI::sendMessage($chatId, "🚧 Bu funksiya tez orada qo'shiladi."),
            '🔐 Admin Panel'          => $this->isAdmin($userId)
                                            ? $this->showAdminPanel($chatId)
                                            : TelegramAPI::sendMessage($chatId, "❌ Ruxsat yo'q."),
            default                   => $this->doSearch($chatId, $userId, $text),
        };
    }

    // =============================================
    // Buyruqlar
    // =============================================
    private function handleCommand(int|string $chatId, int $userId, string $text): void
    {
        $parts   = explode(' ', $text, 2);
        $command = strtolower(explode('@', $parts[0])[0]);

        switch ($command) {
            case '/start': $this->sendWelcome($chatId, $userId); break;
            case '/help':  $this->sendHelp($chatId); break;
            case '/admin':
                if ($this->isAdmin($userId)) $this->showAdminPanel($chatId);
                else TelegramAPI::sendMessage($chatId, "❌ Ruxsat yo'q.");
                break;
            case '/stats':
                if ($this->isAdmin($userId)) $this->sendStats($chatId);
                else TelegramAPI::sendMessage($chatId, "❌ Ruxsat yo'q.");
                break;
        }
    }

    // =============================================
    // Callback
    // =============================================
    private function handleCallback(array $cb): void
    {
        // Callback xabari yo'q bo'lsa (o'chirilgan xabar)
        if (empty($cb['message'])) {
            TelegramAPI::answerCallback($cb['id'], "Xabar topilmadi");
            return;
        }

        $chatId = $cb['message']['chat']['id'];
        $msgId  = $cb['message']['message_id'];
        $userId = $cb['from']['id'];
        $data   = $cb['data'] ?? '';

        TelegramAPI::answerCallback($cb['id']);

        if (str_starts_with($data, 'film:')) {
            $parts  = explode(':', $data);
            $filmId = (int)($parts[1] ?? 0);
            if ($filmId > 0) $this->showFilmEpisodes($chatId, $msgId, $filmId);
            return;
        }

        if (str_starts_with($data, 'ep:')) {
            $parts    = explode(':', $data);
            $seasonId = (int)($parts[1] ?? 0);
            $epNum    = (int)($parts[2] ?? 0);
            if ($seasonId > 0 && $epNum > 0) $this->sendEpisode($chatId, $msgId, $seasonId, $epNum);
            return;
        }

        if (str_starts_with($data, 'season:')) {
            $parts     = explode(':', $data);
            $filmId    = (int)($parts[1] ?? 0);
            $seasonNum = (int)($parts[2] ?? 1);
            if ($filmId > 0) $this->handleSeasonCallback($chatId, $msgId, $filmId, $seasonNum);
            return;
        }

        if (str_starts_with($data, 'page:')) {
            $page = (int)(explode(':', $data)[1] ?? 1);
            if ($page > 0) $this->showAllFilms($chatId, $page, $msgId);
            return;
        }

        if (str_starts_with($data, 'admin:')) {
            if (!$this->isAdmin($userId)) {
                TelegramAPI::answerCallback($cb['id'], "❌ Ruxsat yo'q");
                return;
            }
            $this->handleAdminCallback($chatId, $msgId, $userId, $data);
            return;
        }

        if ($data === 'close') {
            TelegramAPI::deleteMessage($chatId, $msgId);
            return;
        }

        if ($data === 'back:main') {
            TelegramAPI::deleteMessage($chatId, $msgId);
            TelegramAPI::sendMessage($chatId, "🏠 Asosiy menyu:", ['reply_markup' => Keyboard::mainMenu($this->isAdmin($userId))]);
            return;
        }
    }

    // =============================================
    // Qidiruv
    // =============================================
    private function askSearch(int|string $chatId, int $userId): void
    {
        $this->setState($userId, 'waiting_search');
        TelegramAPI::sendMessage($chatId, "🔍 Film nomini yozing:");
    }

    private function askId(int|string $chatId, int $userId): void
    {
        $this->setState($userId, 'waiting_id');
        TelegramAPI::sendMessage($chatId, "🆔 Film ID sini yozing:");
    }

    private function doSearch(int|string $chatId, int $userId, string $query): void
    {
        // Juda qisqa so'rovlarni rad etish
        if (mb_strlen(trim($query)) < 2) {
            TelegramAPI::sendMessage($chatId, "❌ Kamida 2 ta harf kiriting.");
            return;
        }

        TelegramAPI::call('sendChatAction', ['chat_id' => $chatId, 'action' => 'typing']);

        $films = $this->search->searchFilms($query);
        $this->search->logSearch($userId, $query, count($films));

        if (empty($films)) {
            TelegramAPI::sendMessage($chatId,
                "😕 <b>\"" . htmlspecialchars($query) . "\"</b> topilmadi.\nBoshqacha yozib ko'ring.",
                ['reply_markup' => Keyboard::mainMenu($this->isAdmin($userId))]
            );
            return;
        }

        if (count($films) === 1) {
            $this->showFilmEpisodes($chatId, null, $films[0]['id']);
            return;
        }

        TelegramAPI::sendMessage($chatId,
            "🎬 <b>" . count($films) . " ta natija topildi:</b>",
            ['reply_markup' => Keyboard::filmResults($films)]
        );
    }

    // =============================================
    // Film qismlari
    // =============================================
    private function showFilmEpisodes(int|string $chatId, ?int $msgId, int $filmId): void
    {
        $film = $this->search->getFilm($filmId);
        if (!$film) {
            TelegramAPI::sendMessage($chatId, "❌ Film topilmadi.");
            return;
        }

        $seasons = $this->search->getSeasons($filmId);
        if (empty($seasons)) {
            TelegramAPI::sendMessage($chatId, "❌ Hali qismlar yo'q.");
            return;
        }

        // Ko'p mavsum bo'lsa — eng oxirgi mavsumni ko'rsat
        $season   = $seasons[count($seasons) - 1];
        $seasonId = (int)$season['id'];
        $episodes = $this->search->getEpisodes($seasonId);

        if (empty($episodes)) {
            TelegramAPI::sendMessage($chatId, "❌ Qismlar topilmadi.");
            return;
        }

        $total = 0;
        foreach ($seasons as $s) $total += (int)$s['episode_count'];

        $text  = "🎬 <b>" . htmlspecialchars($film['name']) . "</b>\n";
        if ($film['genre']) $text .= "🎭 " . htmlspecialchars($film['genre']) . "\n";
        if (count($seasons) > 1) {
            $text .= "📺 " . count($seasons) . " ta mavsum | ";
        }
        $text .= "📹 Jami <b>$total</b> ta qism\n\n";

        // Ko'p mavsum bo'lsa mavsum tugmalarini ko'rsat
        if (count($seasons) > 1) {
            $text .= "📺 Mavsum tanlang:";
            $keyboard = $this->buildSeasonKeyboard($filmId, $seasons);
        } else {
            $text .= "👇 Qism raqamini tanlang:";
            $keyboard = Keyboard::episodes($filmId, $seasonId, $episodes, 0);
        }

        if ($msgId) {
            TelegramAPI::editMessageText($chatId, $msgId, $text, ['reply_markup' => $keyboard]);
        } else {
            TelegramAPI::sendMessage($chatId, $text, ['reply_markup' => $keyboard]);
        }
    }

    private function buildSeasonKeyboard(int $filmId, array $seasons): array
    {
        $buttons = [];
        foreach ($seasons as $s) {
            $buttons[] = [[
                'text'          => "📺 {$s['season_number']}-mavsum ({$s['episode_count']} qism)",
                'callback_data' => "season:{$filmId}:{$s['season_number']}"
            ]];
        }
        return ['inline_keyboard' => $buttons];
    }

    // =============================================
    // Video yuborish
    // =============================================
    private function sendEpisode(int|string $chatId, ?int $msgId, int $seasonId, int $epNum): void
    {
        $ep = $this->search->getEpisode($seasonId, $epNum);
        if (!$ep) {
            botLog("Qism topilmadi: seasonId=$seasonId, ep=$epNum");
            return;
        }

        // Tugmalarni yangilash
        if ($msgId) {
            $episodes = $this->search->getEpisodes($seasonId);
            $text  = "🎬 <b>" . htmlspecialchars($ep['film_name']) . "</b>\n";
            $text .= "📹 Jami " . count($episodes) . " ta qism\n\n";
            $text .= "▶️ <b>$epNum-qism</b> yuborilmoqda...";
            TelegramAPI::editMessageText($chatId, $msgId, $text, [
                'reply_markup' => Keyboard::episodes((int)$ep['film_id'], $seasonId, $episodes, $epNum)
            ]);
        }

        // Video yuborish
        $caption  = "🎬 <b>" . htmlspecialchars($ep['film_name']) . "</b>";
        if ($ep['season_number'] > 1) $caption .= " | {$ep['season_number']}-mavsum";
        $caption .= " | {$epNum}-qism";

        $duration = $this->formatDuration((int)$ep['duration']);
        $size     = $this->formatSize((int)$ep['file_size']);
        if ($duration) $caption .= "\n⏱ $duration";
        if ($size)     $caption .= " | 📦 $size";

        // copyMessage ishlamasa sendVideo bilan urinish
        $ok = TelegramAPI::copyMessage($chatId, $ep['chat_id'], (int)$ep['message_id']);
        if (!$ok) {
            $ok = TelegramAPI::sendVideo($chatId, $ep['file_id'], $caption);
        }
        if (!$ok) {
            TelegramAPI::sendMessage($chatId, "❌ Video yuborishda xato. Keyinroq urinib ko'ring.");
            return;
        }

        $this->search->incrementViews((int)$ep['film_id'], (int)$ep['id']);
    }

    // =============================================
    // Callback: mavsum tanlash
    // =============================================
    private function handleSeasonCallback(int|string $chatId, int $msgId, int $filmId, int $seasonNum): void
    {
        $seasons  = $this->search->getSeasons($filmId);
        $seasonId = null;
        foreach ($seasons as $s) {
            if ((int)$s['season_number'] === $seasonNum) { $seasonId = (int)$s['id']; break; }
        }
        if (!$seasonId) return;

        $film     = $this->search->getFilm($filmId);
        $episodes = $this->search->getEpisodes($seasonId);
        if (empty($episodes)) return;

        $text  = "🎬 <b>" . htmlspecialchars($film['name'] ?? '') . "</b> — {$seasonNum}-mavsum\n";
        $text .= "📹 " . count($episodes) . " ta qism\n\n";
        $text .= "👇 Qism raqamini tanlang:";

        TelegramAPI::editMessageText($chatId, $msgId, $text, [
            'reply_markup' => Keyboard::episodes($filmId, $seasonId, $episodes, 0)
        ]);
    }

    // =============================================
    // Barcha filmlar
    // =============================================
    private function showAllFilms(int|string $chatId, int $page = 1, ?int $msgId = null): void
    {
        $perPage = 10;
        $total   = $this->search->getTotalFilms();
        $pages   = max(1, (int)ceil($total / $perPage));
        $page    = max(1, min($page, $pages)); // Sahifa chegarasi

        $films = $this->search->getAllFilms($page, $perPage);

        if (empty($films)) {
            TelegramAPI::sendMessage($chatId, "📭 Hozircha filmlar yo'q.");
            return;
        }

        $text = "📋 <b>Barcha filmlar</b> ($page/$pages):\n\n";
        foreach ($films as $i => $film) {
            $num   = ($page - 1) * $perPage + $i + 1;
            $eps   = $film['total_episodes'] ? " ({$film['total_episodes']} qism)" : "";
            $text .= "$num. " . htmlspecialchars($film['name']) . "$eps\n";
        }

        $buttons = array_map(fn($f) => [[
            'text'          => htmlspecialchars($f['name']),
            'callback_data' => "film:{$f['id']}"
        ]], $films);

        $nav = [];
        if ($page > 1)      $nav[] = ['text' => '⬅️', 'callback_data' => "page:" . ($page - 1)];
        if ($page < $pages) $nav[] = ['text' => '➡️', 'callback_data' => "page:" . ($page + 1)];
        if (!empty($nav))   $buttons[] = $nav;

        $keyboard = ['inline_keyboard' => $buttons];

        if ($msgId) TelegramAPI::editMessageText($chatId, $msgId, $text, ['reply_markup' => $keyboard]);
        else        TelegramAPI::sendMessage($chatId, $text, ['reply_markup' => $keyboard]);
    }

    private function showTopFilms(int|string $chatId): void
    {
        $films = $this->search->getTopFilms(10);
        if (empty($films)) {
            TelegramAPI::sendMessage($chatId, "📭 Ma'lumot yo'q.");
            return;
        }

        $text    = "🔥 <b>Eng ko'p ko'rilgan:</b>\n\n";
        $buttons = [];
        foreach ($films as $i => $film) {
            $text     .= ($i + 1) . ". <b>" . htmlspecialchars($film['name']) . "</b> — 👁 {$film['views']}\n";
            $buttons[] = [[
                'text'          => htmlspecialchars($film['name']),
                'callback_data' => "film:{$film['id']}"
            ]];
        }
        TelegramAPI::sendMessage($chatId, $text, ['reply_markup' => ['inline_keyboard' => $buttons]]);
    }

    // =============================================
    // Admin
    // =============================================
    private function showAdminPanel(int|string $chatId): void
    {
        $films    = $this->indexer->getFilmCount();
        $episodes = $this->indexer->getEpisodeCount();
        TelegramAPI::sendMessage($chatId,
            "⚙️ <b>Admin panel</b>\n\n🎬 Filmlar: $films | 📹 Qismlar: $episodes",
            ['reply_markup' => Keyboard::adminPanel()]
        );
    }

    private function handleAdminCallback(int|string $chatId, int $msgId, int $userId, string $data): void
    {
        $action = explode(':', $data)[1] ?? '';
        switch ($action) {
            case 'stats':
                $this->sendStats($chatId, $msgId);
                break;
            case 'films':
                $this->showAllFilms($chatId, 1, $msgId);
                break;
            case 'delete':
                TelegramAPI::editMessageText($chatId, $msgId,
                    "🗑 O'chirmoqchi bo'lgan film <b>ID</b> sini yozing:"
                );
                $this->setState($userId, 'admin_delete');
                break;
            case 'broadcast':
                $userCount = $this->broadcaster->getUserCount();
                TelegramAPI::editMessageText($chatId, $msgId,
                    "📢 <b>Xabar yuborish</b>\n\n"
                    . "👥 Foydalanuvchilar: <b>$userCount</b> ta\n\n"
                    . "Yubormoqchi bo'lgan xabarni yozing:\n"
                    . "<i>(HTML format qo'llaniladi: &lt;b&gt;, &lt;i&gt;, &lt;a&gt;)</i>"
                );
                $this->setState($userId, 'admin_broadcast');
                break;
            case 'backup':
                TelegramAPI::editMessageText($chatId, $msgId,
                    "💾 Backup tayyorlanmoqda..."
                );
                $this->backup->runBackup();
                break;
        }
    }

    private function startBroadcast(int|string $chatId, int $userId, string $message): void
    {
        $userCount = $this->broadcaster->getUserCount();
        if ($userCount === 0) {
            TelegramAPI::sendMessage($chatId, "❌ Foydalanuvchilar yo'q.");
            return;
        }

        // Navbatga qo'shish
        $queued = $this->broadcaster->queueBroadcast($message);

        TelegramAPI::sendMessage($chatId,
            "📤 <b>Broadcast boshlandi!</b>\n\n"
            . "👥 Foydalanuvchilar: <b>$queued</b> ta\n"
            . "⏳ Yuborilmoqda...\n\n"
            . "<i>Har 1000 ta da progress xabari keladi</i>"
        );

        // Background da yuborish (fork)
        $this->broadcaster->processBroadcast($chatId);
    }

    private function deleteFilm(int|string $chatId, int $filmId): void
    {
        $film = $this->search->getFilm($filmId);
        if (!$film) {
            TelegramAPI::sendMessage($chatId, "❌ Film topilmadi. ID: $filmId");
            return;
        }
        $this->db->prepare("DELETE FROM films WHERE id = ?")->execute([$filmId]);
        TelegramAPI::sendMessage($chatId,
            "✅ <b>" . htmlspecialchars($film['name']) . "</b> o'chirildi.",
            ['reply_markup' => Keyboard::adminPanel()]
        );
    }

    // =============================================
    // PDF ro'yxat
    // =============================================
    private function sendFilmListPDF(int|string $chatId): void
    {
        TelegramAPI::call('sendChatAction', ['chat_id' => $chatId, 'action' => 'upload_document']);

        $total = $this->search->getTotalFilms();
        if ($total === 0) {
            TelegramAPI::sendMessage($chatId, "📭 Hozircha animalar yo'q.");
            return;
        }

        // Barcha filmlarni olish
        $films   = $this->search->getAllFilms(1, 9999);
        $tmpFile = sys_get_temp_dir() . '/animalar_' . time() . '.html';

        $gen = new PdfGenerator($films);
        $ok  = $gen->generateHTML($tmpFile);

        if (!$ok || !file_exists($tmpFile)) {
            TelegramAPI::sendMessage($chatId, "❌ Ro'yxat yaratishda xato.");
            return;
        }

        $this->sendDocument(
            $chatId,
            $tmpFile,
            'animalar_royxati.html',
            "📋 Animalar ro'yxati — jami $total ta\n📅 " . date('d.m.Y H:i')
        );

        @unlink($tmpFile);
    }

    /**
     * Fayl yuborish
     */
    private function sendDocument(int|string $chatId, string $filePath, string $fileName, string $caption = ''): void
    {
        $ch = curl_init(TELEGRAM_API . '/sendDocument');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => [
                'chat_id'  => $chatId,
                'caption'  => mb_substr($caption, 0, 1024),
                'document' => new CURLFile($filePath, 'text/html', $fileName),
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 60,
        ]);

        $response = curl_exec($ch);
        $error    = curl_error($ch);

        if ($error) { botLog("sendDocument xatosi: $error"); return; }

        $data = json_decode((string)$response, true);
        if (!($data['ok'] ?? false)) {
            botLog("sendDocument API xatosi: " . ($data['description'] ?? '?'));
        }
    }


        private function sendStats(int|string $chatId, ?int $msgId = null): void
    {
        $films     = $this->indexer->getFilmCount();
        $episodes  = $this->indexer->getEpisodeCount();
        $userCount = $this->broadcaster->getUserCount();
        $top       = $this->search->getTopFilms(5);

        $topText = '';
        foreach ($top as $i => $f) {
            $topText .= ($i + 1) . ". " . htmlspecialchars($f['name']) . " — 👁 {$f['views']}\n";
        }

        $text = "📊 <b>Statistika</b>\n\n"
              . "👥 Foydalanuvchilar: <b>$userCount</b>\n"
              . "🎬 Filmlar: <b>$films</b>\n"
              . "📹 Qismlar: <b>$episodes</b>\n\n"
              . "🏆 <b>Top 5:</b>\n$topText";

        if ($msgId) TelegramAPI::editMessageText($chatId, $msgId, $text);
        else        TelegramAPI::sendMessage($chatId, $text);
    }

    // =============================================
    // Xush kelibsiz / Yordam
    // =============================================
    private function sendWelcome(int|string $chatId, int $userId = 0): void
    {
        TelegramAPI::sendMessage($chatId,
            "👋 <b>Xush kelibsiz!</b>\n\n"
            . "🎬 Anime nomini yozing yoki qidiruv tugmasini bosing!",
            ['reply_markup' => Keyboard::mainMenu($this->isAdmin($userId))]
        );
    }

    private function sendHelp(int|string $chatId): void
    {
        TelegramAPI::sendMessage($chatId,
            "📖 <b>Qo'llanma</b>\n\n"
            . "🔍 <b>Kod orqali qidiruv</b> — anime ID si bilan topish\n"
            . "🎬 <b>Anime Qidiruv</b> — nom bo'yicha qidirish\n"
            . "📋 <b>Ro'yxat</b> — barcha animalar ro'yxati\n\n"
            . "💡 Yoki shunchaki anime nomini yozing — men topaman!"
        );
    }

    private function sendAds(int|string $chatId): void
    {
        TelegramAPI::sendMessage($chatId,
            "📢 <b>Reklama</b>\n\n"
            . "Reklamaga murojaat uchun admin bilan bog'laning."
        );
    }

    // =============================================
    // Holat boshqaruvi
    // =============================================
    private function getState(int $userId): ?string
    {
        try {
            $stmt = $this->db->prepare("SELECT `value` FROM bot_state WHERE `key` = ?");
            $stmt->execute(["state_$userId"]);
            $row = $stmt->fetch();
            return $row ? $row['value'] : null;
        } catch (PDOException $e) { return null; }
    }

    private function setState(int $userId, string $state): void
    {
        try {
            $this->db->prepare(
                "INSERT INTO bot_state (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=?"
            )->execute(["state_$userId", $state, $state]);
        } catch (PDOException $e) {}
    }

    private function clearState(int $userId): void
    {
        try {
            $this->db->prepare("DELETE FROM bot_state WHERE `key` = ?")->execute(["state_$userId"]);
        } catch (PDOException $e) {}
    }

    private function isAdmin(int $userId): bool
    {
        return in_array((string)$userId, ADMIN_IDS);
    }

    private function formatDuration(int $s): string
    {
        if (!$s) return '';
        return sprintf('%d:%02d', intdiv($s, 60), $s % 60);
    }

    private function formatSize(int $b): string
    {
        if (!$b) return '';
        if ($b >= 1_073_741_824) return round($b / 1_073_741_824, 1) . ' GB';
        if ($b >= 1_048_576)     return round($b / 1_048_576, 1) . ' MB';
        return round($b / 1_024, 1) . ' KB';
    }
}
