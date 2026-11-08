<?php
declare(strict_types=1);
namespace Crystal\Payments;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;

final class CampaignAdminController
{
    private const TIMEZONE = 'America/Sao_Paulo';

    public function __construct(private PDO $db, private array $options) {}

    public static function multiplier(string $value): int
    {
        if (!preg_match('/^(?:[1-9]|10)(?:[.,][0-9]{1,2})?$/D', $value)) throw new DomainException('invalid_multiplier');
        $parts = preg_split('/[.,]/', $value);
        $result = (int)$parts[0] * 100 + (int)str_pad($parts[1] ?? '', 2, '0');
        if ($result > 1000) throw new DomainException('invalid_multiplier');
        return $result;
    }

    /** Reject nonexistent and ambiguous local times instead of silently choosing a DST offset. */
    public static function localTime(string $value, string $timezone): int
    {
        if (!in_array($timezone, DateTimeZone::listIdentifiers(), true) && $timezone !== 'UTC') throw new DomainException('invalid_timezone');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $value)) throw new DomainException('invalid_period');
        $wall = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('UTC'));
        if (!$wall || $wall->format('Y-m-d\TH:i') !== $value) throw new DomainException('invalid_period');
        $zone = new DateTimeZone($timezone);
        $offsets = [];
        foreach ($zone->getTransitions($wall->getTimestamp() - 172800, $wall->getTimestamp() + 172800) ?: [] as $transition) $offsets[(int)$transition['offset']] = true;
        $matches = [];
        foreach (array_keys($offsets) as $offset) {
            $candidate = $wall->getTimestamp() - $offset;
            if ((new DateTimeImmutable('@' . $candidate))->setTimezone($zone)->format('Y-m-d\TH:i') === $value) $matches[$candidate] = true;
        }
        if (count($matches) !== 1) throw new DomainException('invalid_period');
        return (int)array_key_first($matches);
    }

    private static function text(array $input, string $key): string
    {
        if (!is_string($input[$key] ?? null)) throw new DomainException('invalid_campaign');
        return trim($input[$key]);
    }

    private static function positive(mixed $value): int
    {
        if (!is_string($value) || !preg_match('/^[1-9][0-9]{0,17}$/D', $value) || (int)$value <= 0) throw new DomainException('invalid_campaign');
        return (int)$value;
    }

    public function handle(string $method, array $input, int $actorId, array &$session): array
    {
        $view = ['available' => false, 'error' => null, 'success' => null, 'campaigns' => [], 'campaign' => null,
            'editor_open' => $method === 'POST' || ($input['new'] ?? null) === '1',
            'campaigns_enabled' => ($this->options['campaigns_enabled'] ?? false) === true, 'history' => [], 'launches' => [], 'catalog' => Catalog::all(), 'preview' => [], 'csrf' => '',
            'action_keys' => [], 'environment' => $this->options['environment'] ?? '', 'form' => []];
        $admin = $this->options['campaign_admin_account_id'] ?? null;
        if (!is_int($admin) || $admin <= 0 || $actorId !== $admin) {
            $view['error'] = 'Acesso restrito à conta de Strack configurada para campanhas.';
            return $view;
        }
        if (!is_bool($this->options['campaigns_enabled'] ?? false)) {
            $view['error'] = 'A configuração de campanhas é inválida.';
            return $view;
        }
        if (!isset($session['campaign_admin_csrf']) || !is_string($session['campaign_admin_csrf'])) $session['campaign_admin_csrf'] = bin2hex(random_bytes(32));
        $view['csrf'] = $session['campaign_admin_csrf'];
        foreach (['save','enable','pause','resume','close'] as $action) $view['action_keys'][$action] = bin2hex(random_bytes(32));
        try {
            $service = new CampaignService($this->db, $this->options);
            $id = isset($input['id']) && $input['id'] !== '' ? self::positive($input['id']) : null;
            if ($method === 'POST') {
                $csrf = $input['csrf'] ?? null;
                if (!is_string($csrf) || !hash_equals($view['csrf'], $csrf)) throw new DomainException('invalid_csrf');
                $action = self::text($input, 'action');
                $reason = self::text($input, 'reason');
                if ($reason === '' || strlen($reason) > 1000) throw new DomainException('reason_required');
                $key = self::text($input, 'action_key');
                if (!preg_match('/^[a-f0-9]{64}$/D', $key)) throw new DomainException('invalid_action_key');
                $revision = isset($input['expected_revision']) && $input['expected_revision'] !== '' ? self::positive($input['expected_revision']) : null;
                if ($action === 'save') {
                    $timezone = self::TIMEZONE;
                    $products = $input['products'] ?? [];
                    if (!is_array($products) || !array_is_list($products) || count($products) > count(Catalog::all())) throw new DomainException('invalid_campaign');
                    foreach ($products as $product) if (!is_string($product)) throw new DomainException('invalid_campaign');
                    $restitution = ($input['restitution_enabled'] ?? '') === '1';
                    if ($restitution && (!is_string($input['launch_id'] ?? null) || !preg_match('/^[1-9][0-9]{0,17}$/D', $input['launch_id']))) throw new DomainException('campaign_launch_required');
                    $config = ['public_id' => self::text($input, 'public_id'), 'name' => self::text($input, 'name'),
                        'environment' => $this->options['environment'], 'timezone' => $timezone,
                        'starts_at' => self::localTime(self::text($input, 'starts_at'), $timezone),
                        'ends_at' => self::text($input, 'ends_at') === '' ? null : self::localTime(self::text($input, 'ends_at'), $timezone),
                        'multiplier' => self::multiplier(self::text($input, 'multiplier')), 'products' => $products,
                        'restitution_enabled' => $restitution, 'launch_id' => $restitution ? self::positive($input['launch_id'] ?? null) : null];
                    $saved = $service->save($id, $config, $actorId, $reason, $key, $revision);
                } elseif (in_array($action, ['enable','pause','resume','close'], true) && $id && $revision) {
                    if (($input['confirm_effect'] ?? '') !== '1') throw new DomainException('confirmation_required');
                    $saved = $service->transition($id, $action, $actorId, $reason, $key, $revision);
                } else throw new DomainException('invalid_campaign');
                $id = (int)$saved['id'];
                $view['success'] = 'Ação registrada. Os contratos de pedidos anteriores foram preservados.';
                if (in_array($action, ['enable','resume'], true) && ($this->options['campaigns_enabled'] ?? false) !== true) $view['success'] .= ' A aplicação geral continua desativada: novos pedidos recebem o catálogo normal, sem bônus ou restituição da campanha.';
            } elseif ($method !== 'GET') throw new DomainException('invalid_campaign');
            $view = $this->populate($view, $service, $id, $actorId);
        } catch (DomainException $error) {
            $messages = ['campaign_launch_required' => 'Para restituir as compras, selecione um lançamento de destino. Se a lista estiver vazia, cadastre-o em Revisão financeira → Operação dos pagamentos → Cadastrar lançamento de destino.', 'invalid_csrf' => 'Sua sessão expirou. Recarregue a página.', 'invalid_period' => 'Data inválida, inexistente ou ambígua no fuso escolhido.',
                'invalid_timezone' => 'Informe um fuso IANA válido.', 'invalid_multiplier' => 'Use multiplicador entre 1,00 e 10,00, com até duas casas decimais.',
                'campaign_revision_conflict' => 'A campanha mudou. Recarregue e confira a revisão antes de confirmar.', 'campaign_overlap' => 'Há outra campanha reservando produtos neste período.',
                'fractional_coins' => 'A combinação de pacote e multiplicador gera fração de coin.', 'reason_required' => 'Informe o motivo da ação.',
                'confirmation_required' => 'Confirme o efeito sobre novos pedidos antes de executar a ação.', 'campaign_contract_locked' => 'Compras existentes impedem mudar ambiente ou promessa de restituição.',
                'action_conflict' => 'A chave da ação já foi usada com outros dados. Recarregue a página.'];
            $view['error'] = $messages[$error->getMessage()] ?? 'A ação não pôde ser concluída. Recarregue a campanha e confira os dados.';
            if ($error->getMessage() === 'campaign_launch_required') {
                try {
                    $view = $this->populate($view, $service, $id, $actorId);
                    foreach (['public_id','name','starts_at','ends_at','multiplier','launch_id','reason','expected_revision'] as $field) {
                        if (is_string($input[$field] ?? null)) $view['form'][$field] = $input[$field];
                    }
                    $view['form']['restitution_enabled'] = true;
                    $view['form']['products'] = array_values(array_filter($input['products'] ?? [], static fn($product) => is_string($product) && in_array($product, array_column(Catalog::all(),'product_id'), true)));
                } catch (\Throwable $unavailable) {
                    // Keep the actionable validation error even if reloading metadata fails.
                }
            }
        } catch (\Throwable $error) {
            $view['error'] = 'Campanhas indisponíveis. Verifique a instalação e consulte o histórico antes de repetir a ação.';
        }
        return $view;
    }
    private function populate(array $view, CampaignService $service, ?int $id, int $actorId): array
    {
        $view['campaigns'] = $service->list($actorId);
        if ($id) {
            $view['campaign'] = $service->get($id, $actorId);
            if (!$view['campaign']) throw new DomainException('campaign_not_found');
            $view['history'] = $service->history($id, $actorId);
        }
        $view['launches'] = $service->listLaunches($actorId);
        $view['available'] = true;
        $c = $view['campaign'];
        $zone = self::TIMEZONE;
        $view['form'] = ['id' => $c['id'] ?? '', 'expected_revision' => $c['current_revision'] ?? '',
            'public_id' => $c['public_id'] ?? '', 'name' => $c['name'] ?? '', 'timezone' => $zone,
            'starts_at' => isset($c['starts_at']) ? (new DateTimeImmutable('@'.$c['starts_at']))->setTimezone(new DateTimeZone($zone))->format('Y-m-d\TH:i') : '',
            'ends_at' => isset($c['ends_at']) ? (new DateTimeImmutable('@'.$c['ends_at']))->setTimezone(new DateTimeZone($zone))->format('Y-m-d\TH:i') : '',
            'multiplier' => number_format(($c['multiplier'] ?? 100) / 100, 2, ',', ''),
            'restitution_enabled' => !empty($c['restitution_enabled']), 'launch_id' => $c['launch_id'] ?? '', 'products' => $c['products'] ?? []];
        foreach (Catalog::all() as $product) {
            $multiplier = $product['product_type'] === 'coins' ? (int)($c['multiplier'] ?? 100) : 100;
            $scaled = $product['quantity'] * $multiplier;
            $view['preview'][] = $product + ['selected' => in_array($product['product_id'], $c['products'] ?? [], true),
                'final_quantity' => intdiv($scaled, 100), 'bonus_quantity' => intdiv($scaled,100)-$product['quantity'], 'fractional' => $scaled % 100 !== 0];
        }
        return $view;
    }

}
