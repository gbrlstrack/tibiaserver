<?php
defined('MYAAC') or die('Direct access not allowed!');

/** Read only the auction's item metadata without building or writing the full item cache. */
function bazaarItemDetails(array $ids, string $path): array
{
    $pending = array_fill_keys(array_map('intval', $ids), true);
    $names = [];
    if (!$pending || !is_readable($path)) return $names;
    $reader = new XMLReader();
    if (!$reader->open($path, null, LIBXML_NONET)) return $names;
    try {
        while ($pending && $reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->name !== 'item') continue;
            $name = $reader->getAttribute('name');
            if ($name === null || $name === '') continue;
            $first = (int)($reader->getAttribute('fromid') ?: $reader->getAttribute('id'));
            $last = (int)($reader->getAttribute('toid') ?: $first);
            $matches = [];
            foreach ($pending as $id => $_) {
                if ($id >= $first && $id <= $last) {
                    $matches[] = $id;
                    unset($pending[$id]);
                }
            }
            if (!$matches) continue;
            $attributes = [];
            if (!$reader->isEmptyElement) {
                $depth = $reader->depth;
                while ($reader->read()) {
                    if ($reader->nodeType === XMLReader::END_ELEMENT && $reader->depth === $depth) break;
                    if ($reader->nodeType === XMLReader::ELEMENT && $reader->name === 'attribute') {
                        $attributes[strtolower($reader->getAttribute('key') ?? '')] = $reader->getAttribute('value') ?? '';
                    }
                }
            }
            $stats = [];
            foreach (['attack' => 'Ataque', 'defense' => 'Defesa', 'armor' => 'Armadura', 'weight' => 'Peso'] as $key => $label) {
                if (!isset($attributes[$key])) continue;
                $value = $key === 'weight' ? number_format((float)$attributes[$key] / 100, 2, ',', '.') . ' oz' : $attributes[$key];
                $stats[] = ['label' => $label, 'value' => $value];
            }
            foreach ($matches as $id) $names[$id] = ['name' => $name, 'description' => $attributes['description'] ?? '', 'stats' => $stats];
        }
    } finally {
        $reader->close();
    }
    return $names;
}

/** Saved current data only. The auction schema has no collection/item snapshot. */
function bazaarSavedSummary($db, int $playerId, bool $history): array
{
    $summary = ['historical' => $history, 'mounts' => null, 'outfits' => null, 'titles' => null, 'locations' => []];
    if ($history) return $summary;
    foreach (['mounts' => ['player_mounts', 'mount_id'], 'outfits' => ['player_outfits', 'outfit_id']] as $key => [$table, $column]) {
        if ($db->hasTableAndColumns($table, ['player_id', $column])) {
            $summary[$key] = (int)$db->query("SELECT COUNT(DISTINCT `$column`) FROM `$table` WHERE player_id=$playerId AND `$column`>0")->fetchColumn();
        }
    }
    foreach (['player_items' => 'Equipamento e mochila', 'player_depotitems' => 'Depot'] as $table => $label) {
        $location = ['label' => $label, 'available' => false, 'items' => [], 'truncated' => false];
        if ($db->hasTableAndColumns($table, ['player_id', 'itemtype'])) {
            $rows = $db->query("SELECT itemtype,COUNT(*) AS entries FROM `$table` WHERE player_id=$playerId AND itemtype>0 GROUP BY itemtype ORDER BY itemtype LIMIT 251")->fetchAll(PDO::FETCH_ASSOC);
            $location['available'] = true;
            $location['truncated'] = count($rows) > 250;
            foreach (array_slice($rows, 0, 250) as $row) {
                $location['items'][] = ['id' => (int)$row['itemtype'], 'entries' => (int)$row['entries']];
            }
        }
        $summary['locations'][] = $location;
    }
    return $summary;
}

/** Rune IDs follow charmRune_t in src/creatures/creatures_definitions.hpp. */
function bazaarCharmRows(int $unlocked): array
{
    $names = ['Wound','Enflame','Poison','Freeze','Zap','Curse','Cripple','Parry','Dodge','Adrenaline Burst','Numb','Cleanse','Bless','Scavenge','Gut','Low Blow','Divine Wrath','Vampiric Embrace',"Void's Call",'Savage Blow','Fatal Hold','Void Inversion','Carnage','Overpower','Overflux'];
    $rows = [];
    foreach ($names as $id => $name) $rows[] = ['name' => $name, 'available' => ($unlocked & (1 << $id)) !== 0];
    return $rows;
}
