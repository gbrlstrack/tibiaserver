<?php
declare(strict_types=1);
namespace Crystal\Payments;

final class PageController
{
    private ?PaymentService $service;
    private $checkout;
    public function __construct(?PaymentService $service, ?callable $checkout = null)
    {
        $this->service = $service;
        $this->checkout = $checkout;
    }

    public function view(int $accountId, array $input, string $method, array &$session, bool $salesEnabled): array
    {
        if (!isset($session['payments_csrf'])) {
            $session['payments_csrf'] = bin2hex(random_bytes(32));
        }
        if (!isset($session['payments_idempotency'])) {
            $session['payments_idempotency'] = bin2hex(random_bytes(32));
        }
        $view = ['catalog' => Catalog::all(), 'csrf' => $session['payments_csrf'],
            'idempotency' => $session['payments_idempotency'], 'sales_enabled' => $salesEnabled,
            'logged' => $accountId > 0, 'order' => null, 'orders' => [], 'error' => null,
            'redirect_url' => null];
        if ($this->service) {
            try { $view['catalog']=$this->service->offers(); }
            catch (\Throwable $error) {
                $view['sales_enabled']=false;
                $view['error']='As ofertas estão temporariamente indisponíveis. Tente novamente mais tarde.';
            }
        }
        if ($accountId <= 0) {
            return $view;
        }
        if (!$this->service) {
            $view['sales_enabled'] = false;
            return $view;
        }
        try {
            if ($method === 'POST') {
                $token = $input['csrf'] ?? null;
                if (!is_string($token) || !hash_equals($session['payments_csrf'], $token)) {
                    $view['error'] = 'Sua sessão de compra expirou. Atualize a página e tente novamente.';
                    return $view;
                }
                $key = $input['idempotency_key'] ?? null;
                if (!is_string($key) || !preg_match('/^[a-f0-9]{64}$/D', $key)) {
                    $view['error'] = 'Solicitação inválida. Atualize a página.';
                    return $view;
                }
                $product = $input['product_id'] ?? null;
                if (!is_string($product)) {
                    $view['error'] = 'Selecione um pacote válido.';
                    return $view;
                }
                // Account and monetary amounts are never accepted from input.
                $revision = $input['offer_revision'] ?? null;
                if ($revision !== null && (!is_string($revision) || strlen($revision)>128)) throw new \DomainException('offer_outdated');
                $order = $this->service->createOrder($accountId, $product, $key, $revision);
                $view['order'] = $order;
                if ($this->checkout) {
                    try { ($this->checkout)($order['public_id']); }
                    catch (\Throwable $error) {
                        $view['error'] = 'O checkout ainda não está disponível. Acompanhe este pedido antes de tentar novamente.';
                    }
                    $view['order'] = $this->service->getOrder($accountId, $order['public_id']);
                }
                $ready = $view['order'];
                if ($ready && $ready['checkout_state'] === 'ready' && !empty($ready['checkout_url']) &&
                    $ready['delivery_status'] !== 'delivered' && empty($ready['review_reason']) &&
                    in_array($ready['financial_status'], ['created', 'pending'], true)) {
                    $view['redirect_url'] = $ready['checkout_url'];
                }
                $session['payments_idempotency'] = bin2hex(random_bytes(32));
                $view['idempotency'] = $session['payments_idempotency'];
            } elseif (isset($input['order'])) {
                if (is_string($input['order']) && preg_match('/^[a-f0-9]{32}$/D', $input['order'])) {
                    $view['order'] = $this->service->getOrder($accountId, $input['order']);
                }
                if (!$view['order']) {
                    $view['error'] = 'Pedido não encontrado.';
                }
            }
            $view['orders'] = $this->service->listOrders($accountId);
        } catch (\Throwable $error) {
            if ($error instanceof \DomainException && in_array($error->getMessage(),['offer_outdated','offer_revision_required'],true)) {
                $view['error']='A oferta mudou ou terminou. Confira os valores atuais e confirme novamente antes de pagar.';
                try { $view['catalog']=$this->service->offers(); $view['orders']=$this->service->listOrders($accountId); }
                catch (\Throwable $unavailable) { $view['sales_enabled']=false; }
            } else {
                $view['error'] = 'Não foi possível concluir a solicitação. Consulte seu histórico antes de tentar novamente.';
            }
        }
        return $view;
    }
}
