<?php
declare(strict_types=1);

require_once __DIR__ . '/../ai-config.php';
require_once __DIR__ . '/../viewer-helpers.php';

function study_gemini_call(string $prompt): ?string
{
    if (!defined('GEMINI_API_KEY') || GEMINI_API_KEY === '' || GEMINI_API_KEY === 'YOUR_GEMINI_API_KEY_HERE' || !function_exists('curl_init')) {
        return null;
    }

    $payload = json_encode([
        'contents' => [['parts' => [['text' => $prompt]]]],
        'generationConfig' => ['temperature' => 0.3, 'maxOutputTokens' => 1800],
    ]);

    $models = array_values(array_unique([GEMINI_MODEL, 'gemini-3.5-flash-lite', 'gemini-3.8-flash', 'gemini-3.5-flash']));
    foreach ($models as $model) {
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . urlencode($model) . ':generateContent?key=' . urlencode(GEMINI_API_KEY);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_TIMEOUT => 35,
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code >= 200 && $code < 300 && is_string($raw)) {
            $json = json_decode($raw, true);
            $text = $json['candidates'][0]['content']['parts'][0]['text'] ?? null;
            if (is_string($text) && trim($text) !== '') {
                return trim($text);
            }
        }
    }
    return null;
}

function study_streak_metrics(int $userId): array
{
    $s = db()->prepare("SELECT DISTINCT activity_date FROM study_activity_logs WHERE user_id = ? ORDER BY activity_date DESC");
    $s->execute([$userId]);
    $dates = array_column($s->fetchAll(), 'activity_date');

    $dateSet = array_flip($dates);
    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));

    $current = 0;
    $cursor = isset($dateSet[$today]) ? $today : (isset($dateSet[$yesterday]) ? $yesterday : null);
    while ($cursor !== null && isset($dateSet[$cursor])) {
        $current++;
        $cursor = date('Y-m-d', strtotime($cursor . ' -1 day'));
    }

    $longest = 0;
    $run = 0;
    $prev = null;
    foreach (array_reverse($dates) as $d) {
        if ($prev !== null && date('Y-m-d', strtotime($prev . ' +1 day')) === $d) {
            $run++;
        } else {
            $run = 1;
        }
        if ($run > $longest) {
            $longest = $run;
        }
        $prev = $d;
    }

    $totalDays = count($dates);
    $totalFocus = (int)db()->query("SELECT COALESCE(SUM(study_minutes), 0) FROM focus_sessions WHERE user_id = {$userId}")->fetchColumn();
    $totalQuizzes = (int)db()->query("SELECT COUNT(*) FROM quiz_attempts WHERE user_id = {$userId}")->fetchColumn();
    $totalMocks = (int)db()->query("SELECT COUNT(*) FROM mock_exam_attempts WHERE user_id = {$userId}")->fetchColumn();

    $badges = [];
    if ($totalDays >= 1) $badges[] = ['icon' => '🌱', 'name' => 'First Step', 'desc' => 'Completed your first study activity'];
    if ($longest >= 3) $badges[] = ['icon' => '🔥', 'name' => '3-Day Streak', 'desc' => 'Studied 3 consecutive days'];
    if ($longest >= 7) $badges[] = ['icon' => '🏆', 'name' => '7-Day Scholar', 'desc' => 'Maintained a 7-day study streak'];
    if ($totalFocus >= 60) $badges[] = ['icon' => '⏱️', 'name' => 'Focus Pro', 'desc' => 'Completed 60+ minutes of focus sessions'];
    if ($totalQuizzes + $totalMocks >= 3) $badges[] = ['icon' => '🎯', 'name' => 'Exam Ready', 'desc' => 'Completed 3+ quizzes or mock exams'];

    return [
        'current_streak' => $current,
        'longest_streak' => $longest,
        'active_days' => $totalDays,
        'dates' => $dates,
        'total_focus_minutes' => $totalFocus,
        'badges' => $badges,
    ];
}

function study_subject_performance(int $userId): array
{
    $bySubject = [];

    $qStmt = db()->prepare("SELECT subject, score, total_questions, created_at FROM quiz_attempts WHERE user_id = ? ORDER BY created_at ASC");
    $qStmt->execute([$userId]);
    foreach ($qStmt->fetchAll() as $r) {
        $sub = (string)$r['subject'];
        $pct = (int)$r['total_questions'] > 0 ? round(((float)$r['score'] / (int)$r['total_questions']) * 100, 1) : 0;
        $bySubject[$sub]['scores'][] = $pct;
    }

    $mStmt = db()->prepare("SELECT subject, score, max_score, created_at FROM mock_exam_attempts WHERE user_id = ? ORDER BY created_at ASC");
    $mStmt->execute([$userId]);
    foreach ($mStmt->fetchAll() as $r) {
        $sub = (string)$r['subject'];
        $pct = (float)$r['max_score'] > 0 ? round(((float)$r['score'] / (float)$r['max_score']) * 100, 1) : 0;
        $bySubject[$sub]['scores'][] = $pct;
    }

    $summary = [];
    foreach ($bySubject as $subject => $info) {
        $scores = $info['scores'];
        $count = count($scores);
        $avg = round(array_sum($scores) / $count, 1);
        $latest = $scores[$count - 1];
        $prev = $count >= 2 ? $scores[$count - 2] : $latest;
        $delta = round($latest - $prev, 1);
        $summary[] = [
            'subject' => $subject,
            'attempts' => $count,
            'avg_pct' => $avg,
            'prev_pct' => $prev,
            'latest_pct' => $latest,
            'delta' => $delta,
            'is_weak' => $avg < 60,
        ];
    }

    usort($summary, fn($a, $b) => $a['avg_pct'] <=> $b['avg_pct']);
    return $summary;
}
