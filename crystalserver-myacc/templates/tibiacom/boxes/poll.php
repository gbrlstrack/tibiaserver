<?php

if (PAGE !== 'news') {
    return;
}

try {
    $poll = $db->query('SELECT `id`, `question` FROM `myaac_polls` WHERE `end` > ' . time() . ' ORDER BY `end`, `id` LIMIT 1')
        ->fetch(PDO::FETCH_ASSOC);
    if ($poll !== false) {
        echo $twig->render('poll-panel.html.twig', ['poll' => $poll]);
    }
} catch (Throwable $error) {
    error_log('Poll sidebar unavailable: ' . get_class($error) . ' (' . $error->getCode() . ')');
}
