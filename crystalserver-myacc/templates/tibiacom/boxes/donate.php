<?php

$twig->display('donate-panel.html.twig', [
    'payments_url' => getLink('payments'),
]);
