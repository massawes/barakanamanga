<?php
/**
 * NECTA results of Namanga Secondary School (centre S2911), updated automatically (owner 2026-11-25).
 *
 * The list of years that have results is kept in uploads/.necta-results.json.
 * cron/necta-check.php (run every 3 hours by cron on the VPS) asks the NECTA website whether a newer
 * year has been published. When it finds one it adds the year and posts an announcement on the home page.
 * Nobody needs to edit any file when new results come out.
 */

const NECTA_CENTRE = 'S2911';
const NECTA_FIRST_YEAR = 2020;
const NECTA_STATE_FILE = __DIR__ . '/../uploads/.necta-results.json';

// form key => exam details. NECTA's addresses: CSEE uses "s2911.htm", FTNA uses "S2911.htm".
const NECTA_EXAMS = [
    'form4' => ['label' => 'Form 4', 'exam' => 'CSEE', 'name' => 'Certificate of Secondary Education Examination', 'folder' => 'csee', 'file' => 's2911'],
    'form2' => ['label' => 'Form 2', 'exam' => 'FTNA', 'name' => 'Form Two National Assessment', 'folder' => 'ftna', 'file' => 'S2911'],
];

// Years checked by hand on 2026-11-25 (always shown, even before the first automatic check).
const NECTA_VERIFIED_YEARS = [
    'form4' => [2022, 2023, 2024, 2025],
    'form2' => [2022, 2023, 2024, 2025],
];

// NECTA moves its results between addresses: up to 2025 onlinesys, FTNA 2026 is on matokeo.necta.go.tz.
const NECTA_HOSTS = ['https://matokeo.necta.go.tz', 'https://onlinesys.necta.go.tz'];
// Days after we find new results during which the site shows the "NEW" alert bar.
const NECTA_NEW_DAYS = 45;

/** Address of the official page: the one where the results were found, else the usual address. */
function necta_result_url(string $form, int $year): string
{
    $found = necta_state()['details']["$form-$year"]['url'] ?? '';
    if ($found !== '') {
        return $found;
    }
    $e = NECTA_EXAMS[$form];
    return 'https://onlinesys.necta.go.tz/results/' . $year . '/' . $e['folder'] . '/results/' . $e['file'] . '.htm';
}

/** Every address where NECTA may have put the page (both websites, "S2911" and "s2911"). */
function necta_candidate_urls(string $form, int $year): array
{
    $urls = [];
    foreach (NECTA_HOSTS as $host) {
        foreach ([NECTA_CENTRE, strtolower(NECTA_CENTRE)] as $file) {
            $urls[] = $host . '/results/' . $year . '/' . NECTA_EXAMS[$form]['folder'] . '/results/' . $file . '.htm';
        }
    }
    return $urls;
}

/**
 * Reads the school's numbers from a NECTA page: divisions (F, M, T), GPA and grade.
 * Returns [] when the page looks different from what we know, so wrong numbers are never shown.
 */
function necta_parse_summary(string $html): array
{
    $text = html_entity_decode(preg_replace('/<[^>]*>/', ' ', $html), ENT_QUOTES, 'UTF-8');
    $text = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? '');
    $row = '((?:\d+ ){4}\d+)';
    if (!preg_match("/SEX I II III IV 0 F $row M $row T $row/", $text, $m)) {
        return [];
    }
    $div = [];
    foreach (['F', 'M', 'T'] as $i => $sex) {
        $div[$sex] = array_map('intval', explode(' ', $m[$i + 1]));
    }
    foreach ($div['T'] as $i => $total) {
        if ($div['F'][$i] + $div['M'][$i] !== $total) {
            return [];
        }
    }
    if (array_sum($div['T']) === 0) {
        return [];
    }
    $out = ['div' => $div];
    if (preg_match('/EXAMINATION CENTRE GPA ([\d.]+)(?: GRADE ([A-F]) \(([A-Z ]+)\))?/', $text, $g)) {
        $out['gpa'] = $g[1];
        if (isset($g[3])) {
            $out['grade'] = $g[2] . ' (' . ucwords(strtolower($g[3])) . ')';
        }
    }
    return $out;
}

/** Title of the announcement posted for new results. */
function necta_announcement_title(string $form, int $year): string
{
    return NECTA_EXAMS[$form]['label'] . ' (' . NECTA_EXAMS[$form]['exam'] . ') ' . $year . ' results are out';
}

/** The results found most recently (for the home page and the alert bar), or null. */
function necta_headline(): ?array
{
    $best = null;
    foreach (necta_state()['details'] as $key => $d) {
        [$form, $year] = explode('-', $key) + [1 => 0];
        if (!isset(NECTA_EXAMS[$form]) || ($best && $d['found_at'] <= $best['found_at'])) {
            continue;
        }
        $best = $d + [
            'form' => $form, 'year' => (int) $year,
            'label' => NECTA_EXAMS[$form]['label'], 'exam' => NECTA_EXAMS[$form]['exam'],
            'sw' => $form === 'form4' ? 'Kidato cha Nne' : 'Kidato cha Pili',
            'title' => necta_announcement_title($form, (int) $year),
            'is_new' => time() - $d['found_at'] < NECTA_NEW_DAYS * 86400,
        ];
    }
    return $best;
}

/** One true sentence about the results, e.g. "All 400 students with results passed", or ''. */
function necta_summary_sentence(array $d): string
{
    if (empty($d['div'])) {
        return '';
    }
    $t = $d['div']['T'];
    $total = array_sum($t);
    $passed = $total - $t[4];
    return ($passed === $total ? "All $total students with results passed" : "$passed of $total students with results passed")
        . " (Division I: $t[0], II: $t[1], III: $t[2], IV: $t[3], 0: $t[4])";
}

/** WhatsApp link that shares the results. */
function necta_share_url(array $h): string
{
    return 'https://wa.me/?text=' . rawurlencode('Matokeo ya ' . $h['sw'] . ' (' . $h['exam'] . ') ' . $h['year']
        . ' ya Shule ya Sekondari Namanga yametoka. Yaone hapa: ' . SCHOOL_URL . '/results.php?form=' . $h['form']);
}
/** ['form4' => [years...], 'form2' => [...], 'checked_at' => timestamp|null] */
function necta_state(): array
{
    $state = ['form4' => NECTA_VERIFIED_YEARS['form4'], 'form2' => NECTA_VERIFIED_YEARS['form2'], 'checked_at' => null, 'details' => []];
    $saved = is_file(NECTA_STATE_FILE) ? json_decode((string) file_get_contents(NECTA_STATE_FILE), true) : null;
    if (is_array($saved)) {
        foreach (array_keys(NECTA_EXAMS) as $form) {
            $state[$form] = array_values(array_unique(array_map('intval', array_merge($state[$form], (array) ($saved[$form] ?? [])))));
        }
        $state['details'] = is_array($saved['details'] ?? null) ? $saved['details'] : [];
        $state['checked_at'] = isset($saved['checked_at']) ? (int) $saved['checked_at'] : null;
    }
    foreach (array_keys(NECTA_EXAMS) as $form) {
        rsort($state[$form]);
    }
    return $state;
}

/** Years to list on the results page, newest first: up to this year, back to NECTA_FIRST_YEAR. */
function necta_years_to_show(array $state): array
{
    $newest = max((int) date('Y'), ...array_merge($state['form4'], $state['form2']));
    return range($newest, NECTA_FIRST_YEAR);
}

/** Looks for the school's page at every known NECTA address. Returns ['url' => ..., numbers...] or null. */
function necta_find_results(string $form, int $year): ?array
{
    foreach (necta_candidate_urls($form, $year) as $url) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; NamangaSecondarySchool/1.0; +https://namangasecondary.sc.tz)',
        ]);
        $body = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        // The page must really be ours (NECTA answers some missing pages with an error page).
        if ($code === 200 && stripos($body, 'NAMANGA') !== false) {
            return ['url' => $url] + necta_parse_summary($body);
        }
    }
    return null;
}
/**
 * Looks for results newer than the ones we know (this year and last year only), saves them,
 * and posts an announcement for each new one. Returns the list of new [form, year] found.
 */
function necta_check_for_new_results(PDO $pdo, ?callable $log = null): array
{
    $log = $log ?? static function (string $line): void {};
    $state = necta_state();
    $found = [];
    $thisYear = (int) date('Y');
    foreach (NECTA_EXAMS as $form => $exam) {
        foreach ([$thisYear, $thisYear - 1] as $year) {
            if (in_array($year, $state[$form], true)) {
                continue;
            }
            $page = necta_find_results($form, $year);
            $published = $page !== null;
            $log($exam['exam'] . " $year: " . ($published ? 'PUBLISHED' : 'not yet'));
            if ($published) {
                $state[$form][] = $year;
                $state['details']["$form-$year"] = $page + ['found_at' => time()];
                $found[] = [$form, $year];
            }
        }
        rsort($state[$form]);
    }
    $state['checked_at'] = time();
    file_put_contents(NECTA_STATE_FILE, json_encode($state, JSON_PRETTY_PRINT), LOCK_EX);

    foreach ($found as [$form, $year]) {
        $exam = NECTA_EXAMS[$form];
        $title = necta_announcement_title($form, $year);
        $summary = necta_summary_sentence($state['details']["$form-$year"]);
        $exists = $pdo->prepare('SELECT COUNT(*) FROM announcements WHERE title = :t');
        $exists->execute(['t' => $title]);
        if ((int) $exists->fetchColumn() > 0) {
            continue;
        }
        $body = 'The National Examinations Council of Tanzania (NECTA) has published the ' . $exam['name'] . ' (' . $exam['exam'] . ') '
            . $year . ' results for Namanga Secondary School (' . NECTA_CENTRE . ").\n\n"
            . ($summary !== '' ? $summary . ".\n\n" : '')
            . "Open the official results on the NECTA website:\n" . necta_result_url($form, $year) . "\n\n"
            . 'All our NECTA results: ' . SCHOOL_URL . '/results.php?form=' . $form;
        $pdo->prepare("INSERT INTO announcements (title, body, category, published_on, is_published) VALUES (:t, :b, 'news', CURDATE(), 1)")
            ->execute(['t' => $title, 'b' => $body]);
        $log("announcement posted: $title");
    }
    return $found;
}
