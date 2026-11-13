<?php
$title = 'Creatures';
$race = filter_input(INPUT_GET, 'race');
$eclipseCreatures = ($template_name ?? '') === 'tibiacom' && !empty($config['eclipse_enabled']);
if ($eclipseCreatures) {
    // The legacy catalogue is also used through the @legacy namespace. Refresh
    // this page's templates as the web user, without clearing shared caches.
    $creaturesTwig = clone $twig;
    $creaturesTwig->enableAutoReload();
}

if (empty($race)) {
	$monsterquery = $SQL->query('SELECT `boostname`, `looktype`, `lookfeet` , `looklegs` , `lookhead` , `lookbody` , `lookaddons` , `lookmount`   FROM `boosted_creature`')->fetch();
	if ($eclipseCreatures && !$monsterquery) {
		$creaturesTwig->display('eclipse/pages/content/creatures.html.twig', ['mode' => 'list']);
		return;
	}

	$monstername = $monsterquery['boostname'];
	$monstertype = $monsterquery['looktype'];
	$monsterfeet = $monsterquery['lookfeet'];
	$monsterlegs = $monsterquery['looklegs'];
	$monsterhead = $monsterquery['lookhead'];
	$monsterbody = $monsterquery['lookbody'];
	$monsteraddons = $monsterquery['lookaddons'];
	$monstermount = $monsterquery['lookmount'];

	$replaces = [];
	$replaces['boosted_monster_name'] = $monsterquery['boostname'];
	$replaces['boosted_monster_uri'] = str_replace(' ', '', strtolower($monsterquery['boostname']));
	$replaces['boosted_monster_image'] = "{$config['outfit_images_url']}?id={$monstertype}&addons={$monsteraddons}&head={$monsterhead}&body={$monsterbody}&legs={$monsterlegs}&feet={$monsterfeet}&mount={$monstermount}";

	if ($eclipseCreatures) {
		$creaturesTwig->display('eclipse/pages/content/creatures.html.twig', $replaces + ['mode' => 'list']);
	} else {
		echo $twig->render('library/library.html.twig', $replaces);
	}

	return;
}

if (!ctype_alnum($race)) {
	if ($eclipseCreatures) {
		$creaturesTwig->display('eclipse/pages/content/creatures.html.twig', ['mode' => 'missing']);
	} else {
		echo 'Race contains illegal letters (a-z, A-Z and 0-9 only!).';
	}
	return;
}

$file = 'library/' . $race . '.html.twig';
if ($eclipseCreatures) {
	$creaturesTwig->display('eclipse/pages/content/creatures.html.twig', [
		'mode' => file_exists(SYSTEM . 'templates/' . $file) ? 'detail' : 'missing',
		'creature_template' => $file,
	]);
} elseif (file_exists(SYSTEM . 'templates/' . $file)) {
	echo $twig->render($file);
}
