<?php
$diasemana = array('domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sabado');
$data = date('Y-m-d');
$diasemana_numero = date('w', strtotime($data));
		
if($diasemana[$diasemana_numero] == 'domingo'){
	$rashid_city = 'Carlin';
}
if($diasemana[$diasemana_numero] == 'segunda'){
	$rashid_city = 'Svargrond';
}
if($diasemana[$diasemana_numero] == 'terça'){
	$rashid_city = 'Liberty Bay';
}
if($diasemana[$diasemana_numero] == 'quarta'){
	$rashid_city = 'Port Hope';
}
if($diasemana[$diasemana_numero] == 'quinta'){
	$rashid_city = 'Ankrahmun';
}
if($diasemana[$diasemana_numero] == 'sexta'){
	$rashid_city = 'Darashia';
}
if($diasemana[$diasemana_numero] == 'sabado'){
	$rashid_city = 'Edron';
}

$twig->display('rashid.html.twig', [
    'title' => 'Rashid',
    'panel_id' => 'rashid-panel',
    'city' => $rashid_city,
    'portrait_url' => $template_path . '/images/themeboxes/rashid/Rashid.gif',
]);
