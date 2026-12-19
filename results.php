<?php
require_once __DIR__ . '/includes/bootstrap.php';

// Official NECTA results pages for Namanga Secondary School (S2911).
// The list of years updates itself: cron/necta-check.php asks NECTA every 3 hours and adds
// a new year as soon as it is published (see includes/necta-results.php). No file to edit.
$state = necta_state();
$years = necta_years_to_show($state);
$thisYear = (int) date('Y');
$exams = NECTA_EXAMS;

$selected = $_GET['form'] ?? '';
$examSelected = isset($exams[$selected]);

$base = base_url();

if ($examSelected) {
    $exam = $exams[$selected];
    $sw = $selected === 'form4' ? 'Kidato cha Nne' : 'Kidato cha Pili';
    $pageTitle = 'Matokeo ya ' . $sw . ' (' . $exam['exam'] . ') | ' . $exam['label'] . ' Results | Namanga Secondary School';
    $pageDescription = 'Matokeo ya ' . $sw . ' (' . $exam['label'] . ' ' . $exam['exam'] . ') ya NECTA kwa kila mwaka, Shule ya Sekondari Namanga (S2911), Longido, Arusha. Namanga Secondary School ' . $exam['exam'] . ' results with links to the official NECTA pages.';
} else {
    $pageTitle = 'Matokeo ya NECTA Kidato cha Pili na cha Nne | NECTA Results | Namanga Secondary School';
    $pageDescription = 'Matokeo ya NECTA ya Kidato cha Nne (CSEE) na Kidato cha Pili (FTNA), Shule ya Sekondari Namanga (S2911). Namanga Secondary School Form 4 and Form 2 results by year, with links to the official NECTA pages.';
}

include __DIR__ . '/includes/header.php';
?>

<section class="page-header">
    <div class="container">
        <h1><?= $examSelected ? e('Matokeo ya ' . $sw . ' (' . $exam['label'] . ' ' . $exam['exam'] . ')') : 'NECTA Results &middot; Matokeo ya NECTA' ?></h1>
        <p><?= $examSelected ? e($exam['label'] . ' (' . $exam['exam'] . ') — official NECTA results for Namanga Secondary School. Matokeo rasmi ya NECTA ya Shule ya Sekondari Namanga.') : 'Choose a Form to see official NECTA results. Chagua kidato kuona matokeo rasmi ya NECTA.' ?></p>
    </div>
</section>

<section class="page-content">
    <div class="container">

        <?php if (!$examSelected): ?>

            <div class="photo-cards-grid">
                <?php foreach ($exams as $key => $info): ?>
                    <?= render_photo_card($base . '/results.php?form=' . $key, 'results-' . $key, $info['label'],
                        $info['exam'] . ' — ' . $info['name'] . '.', count_label(count($state[$key]), 'year'), 'View ' . $info['label'] . ' Results') ?>
                <?php endforeach; ?>
            </div>
            <p class="field-hint" style="text-align:center;margin-top:18px;">New results are added here automatically as soon as NECTA publishes them.
                For term and school examination results, use the <a href="https://results.namangasecondary.sc.tz">Student Result System</a>.</p>

        <?php else: ?>

            <p><a href="<?= e($base) ?>/results.php" class="back-link">&larr; Back to Form selection</a></p>
            <div class="section-title-row">
                <h2 class="section-title-left"><?= e($exam['label']) ?> Results (<?= e($exam['exam']) ?>)</h2>
            </div>

            <div class="resource-link-list">
                <?php foreach ($years as $year): ?>
                    <?php if (in_array($year, $state[$selected], true)): ?>
                        <a class="resource-link-item" href="<?= e(necta_result_url($selected, $year)) ?>" target="_blank" rel="noopener">
                            <span class="resource-link-main">
                                <span class="resource-link-title"><?= e($exam['exam']) ?> <?= $year ?> Results</span>
                                <span class="resource-link-meta">
                                    <span class="file-size">Opens on the NECTA website</span>
                                </span>
                            </span>
                            <span class="resource-link-arrow">&rsaquo;</span>
                        </a>
                    <?php else: ?>
                        <div class="resource-link-item">
                            <span class="resource-link-main">
                                <span class="resource-link-title"><?= e($exam['exam']) ?> <?= $year ?> Results</span>
                                <span class="resource-link-meta">
                                    <span class="file-size"><?= $year >= $thisYear - 1
                                        ? 'Not out yet — will appear here automatically when NECTA publishes them'
                                        : 'Not available on the NECTA website' ?></span>
                                </span>
                            </span>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>

        <?php endif; ?>

    </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
