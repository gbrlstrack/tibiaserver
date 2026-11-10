<?php

$twig = require __DIR__ . '/../fixture/eclipse/bootstrap.php';

define('MYAAC', true);
define('BASE_URL', '/');

function configLua($key)
{
    return $key === 'serverName' ? 'StrackOT' : null;
}

function renderContentPage($page, array $config, array $request, $twig, $template_name = 'tibiacom')
{
    global $eclipseSiteRoot;
    $_GET = $request;
    $template_path = 'templates/' . $template_name;
    ob_start();
    require $eclipseSiteRoot . '/system/pages/' . $page . '.php';
    return ob_get_clean();
}

function expectContent($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$config = ['eclipse_enabled' => true, 'client_link' => 'https://downloads.example/client.exe'];
$download = renderContentPage('downloadclient', $config, [], $twig);
expectContent(strpos($download, 'href="https://downloads.example/client.exe"') !== false, 'Configured download URL missing');
expectContent(strpos($download, 'eclipse-button') !== false, 'Download button missing');

$agreement = renderContentPage('downloadclient', $config, [
    'subtopic' => 'downloadclient',
    'step' => 'downloadagreement',
], $twig);
expectContent(strpos($agreement, 'method="post" action="?subtopic=downloadclient"') !== false, 'Agreement POST contract changed');
expectContent(strpos($agreement, 'BattlEye End-User Licence Agreement') !== false, 'Agreement text missing');
expectContent(strpos($agreement, $config['client_link']) === false, 'Agreement bypassed its action');

$unavailable = renderContentPage('downloadclient', ['eclipse_enabled' => true], [], $twig);
expectContent(strpos($unavailable, 'ec-alert--warning') !== false, 'Missing download link should show a warning');
$legacy = renderContentPage('downloadclient', $config, ['subtopic' => 'downloadclient'], $twig, 'kathrine');
expectContent(strpos($legacy, 'TableContainer') !== false && strpos($legacy, 'eclipse-button') === false, 'Other theme must keep legacy download');

$directory = sys_get_temp_dir() . '/strackot-eclipse-content-' . bin2hex(random_bytes(6));
mkdir($directory . '/XML', 0700, true);
$month = new DateTimeImmutable('first day of this month');
$start = $month->setDate((int) $month->format('Y'), (int) $month->format('n'), 8)->format('m/d/Y');
$end = $month->setDate((int) $month->format('Y'), (int) $month->format('n'), 9)->format('m/d/Y');
$xmlPath = $directory . '/XML/events.xml';
file_put_contents($xmlPath, '<events><event name="Feira da Aurora" startdate="' . $start
    . '" enddate="' . $end . '"><description description="Evento de teste"/>'
    . '<colors colordark="#555"/></event></events>');
try {
    $calendarConfig = ['eclipse_enabled' => true, 'data_path' => $directory . '/'];
    $config = $calendarConfig;
    if (in_array('--legacy-calendar', $argv, true)) {
        $legacyCalendar = renderContentPage('eventcalendar', $calendarConfig, [], $twig, 'kathrine');
        expectContent(strpos($legacyCalendar, 'eventscheduletable') !== false, 'Other theme must keep legacy calendar');
        expectContent(substr_count($legacyCalendar, "class='event_name'") === 2, 'Legacy date range differs from the fixture');
    } else {
        $calendar = renderContentPage('eventcalendar', $calendarConfig, [], $twig);
        expectContent(substr_count($calendar, 'Feira da Aurora') === 2, 'Calendar should include both endpoints');
        expectContent(preg_match('~<strong>8</strong>\\s*<details><summary>Feira da Aurora~', $calendar) === 1, 'Calendar start day changed');
        expectContent(preg_match('~<strong>9</strong>\\s*<details><summary>Feira da Aurora~', $calendar) === 1, 'Calendar end day changed');
        expectContent(strpos($calendar, 'aria-current="date"') !== false, 'Calendar should identify today');
    }
} finally {
    unlink($xmlPath);
    rmdir($directory . '/XML');
    rmdir($directory);
}

echo "Eclipse content controller fixtures passed\n";
