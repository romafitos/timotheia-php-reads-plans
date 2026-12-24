<?php
declare(strict_types=1);
namespace Timotheia;

/**
 * Timotheia SDK port (PHP) — reads and plans only.
 *
 * Reads a deal (agreement status, next actions, inbox, receipt, templates,
 * info, precheck) and plans one with a preview (planDeal() /
 * previewAgreement() / dryRun()): the server returns the exact transaction
 * steps it would create, with dryRun:true. Nothing is signed and nothing is
 * sent on-chain by this client; there is no wallet, no key and no send path
 * at all. That mirrors the reference JS SDK's public read surface
 * (agreement(), agreementNext(), templates(), dryRun(),
 * settlementReceipt(), precheckTimotheia()) without its wallet machinery.
 *
 * Zero dependencies: PHP 8.1+ streams (or an injected transport callable
 * for tests / custom HTTP stacks). Amounts stay decimal strings end-to-end
 * (never float).
 */
final class TimotheiaClient
{
    public const DEFAULT_BASE = 'https://api.timotheia.com';
    public const CHAINS = ['robinhood', 'base', 'arc', 'elysium', 'solana'];
    public const TEMPLATES = [
        'delivery_vs_payment', 'arbiter_escrow', 'two_of_three', 'panel', 'optimistic',
        'confirmed_with_cooling', 'milestones', 'scheduled_payment', 'recurring_payment',
        'split_payment', 'after_deal', 'balance_trigger', 'price_trigger',
        'token_price_trigger', 'performance_bond',
    ];
    private const MAX_BODY = 4_000_000;

    private string $base;
    private string $chain;
    /** @var callable(string,string,?string):array{0:int,1:string} */
    private $transport;

    /**
     * @param null|callable(string,string,?string):array{0:int,1:string} $transport
     *        Receives (method, url, jsonBody) and returns [status, body].
     */
    public function __construct(string $chain = 'robinhood', string $baseUrl = self::DEFAULT_BASE, ?callable $transport = null)
    {
        $this->base = rtrim($baseUrl, '/');
        $this->chain = self::normChain($chain);
        $this->transport = $transport ?? self::defaultTransport();
    }
    public function chain(): string { return $this->chain; }
    public function baseUrl(): string { return $this->base; }

    private static function defaultTransport(): callable
    {
        return static function (string $method, string $url, ?string $body): array {
            $header = "accept: application/json\r\n";
            if ($body !== null) $header .= "content-type: application/json\r\n";
            $ctx = stream_context_create(['http' => [
                'method' => $method, 'header' => $header, 'content' => $body ?? '',
                'timeout' => 30, 'ignore_errors' => true, 'follow_location' => 0,
            ]]);
            $text = @file_get_contents($url, false, $ctx);
            if ($text === false) throw new TimotheiaException('network', "request failed: $method $url");
            $status = 0;
            foreach ($http_response_header ?? [] as $h) {
                if (preg_match('#^HTTP/\S+ (\d+)#', $h, $m)) $status = (int)$m[1];
            }
            return [$status, $text];
        };
    }

    // ---- validation (local, before any request) ----
    public static function normChain(string $chain): string
    {
        $c = strtolower(trim($chain));
        if (!in_array($c, self::CHAINS, true))
            throw new TimotheiaException('bad_chain', 'chain must be one of ' . implode(', ', self::CHAINS) . ", got: $chain");
        return $c;
    }
    public static function requireAddress(string $field, mixed $v): string
    {
        $s = is_scalar($v) ? trim((string)$v) : '';
        if (!preg_match('/^0x[0-9a-fA-F]{40}$/', $s))
            throw new TimotheiaException('bad_address', "$field must be a 0x + 40 hex address, got: " . var_export($v, true));
        if (strcasecmp($s, '0x' . str_repeat('0', 40)) === 0)
            throw new TimotheiaException('bad_address', "$field must not be the zero address");
        return $s;
    }
    /** Decimal-string amount, > 0, at most $maxDecimals fractional digits. Never via float. */
    public static function requireAmount(string $field, mixed $v, int $maxDecimals = 18): string
    {
        $s = is_scalar($v) ? trim((string)$v) : '';
        if (!preg_match('/^\d+(\.\d+)?$/', $s))
            throw new TimotheiaException('bad_amount', "$field must be a positive decimal string like \"5\" or \"0.25\", got: " . var_export($v, true));
        $dot = strpos($s, '.');
        if ($dot !== false && strlen($s) - $dot - 1 > $maxDecimals)
            throw new TimotheiaException('bad_amount', "$field has more than $maxDecimals decimals: $s");
        if (preg_match('/^0+(\.0+)?$/', $s))
            throw new TimotheiaException('bad_amount', "$field must be > 0, got: $s");
        return $s;
    }
    public static function requireTemplate(mixed $v): string
    {
        $s = is_scalar($v) ? trim((string)$v) : '';
        if (!in_array($s, self::TEMPLATES, true))
            throw new TimotheiaException('bad_template', 'template must be one of ' . implode(', ', self::TEMPLATES) . ', got: ' . var_export($v, true));
        return $s;
    }
    private static function requireId(string $field, mixed $v): string
    {
        $s = is_scalar($v) ? trim((string)$v) : '';
        if ($s === '' || strpbrk($s, '/?#') !== false)
            throw new TimotheiaException('bad_id', "$field must be a non-empty id, got: " . var_export($v, true));
        return $s;
    }

    // ---- core call ----
    /** @return array<string,mixed> */
    private function call(string $method, string $path, ?array $body = null): array
    {
        $json = $body === null ? null : json_encode($body, JSON_UNESCAPED_SLASHES);
        if ($json === false) throw new TimotheiaException('bad_json', 'could not encode request body');
        [$status, $text] = ($this->transport)($method, $this->base . $path, $json);
        if (!is_string($text) || strlen($text) > self::MAX_BODY)
            throw new TimotheiaException('bad_response', 'response missing or larger than ' . self::MAX_BODY . ' bytes', (int)$status);
        $j = json_decode($text, true);
        if (!is_array($j)) {
            if ($status >= 400) throw new TimotheiaException("http_$status", "Timotheia API $status: " . substr($text, 0, 200), (int)$status);
            throw new TimotheiaException('bad_json', 'response is not a JSON object', (int)$status);
        }
        if ($status >= 400) {
            $code = "http_$status"; $msg = "Timotheia API $status";
            $err = $j['error'] ?? null;
            if (is_array($err)) {
                if (isset($err['code'])) $code = (string)$err['code'];
                if (isset($err['message'])) $msg = (string)$err['message'];
            } elseif ($err !== null) $msg = (string)$err;
            throw new TimotheiaException($code, $msg, (int)$status);
        }
        return $j;
    }
    private function withChain(string $path): string
    {
        if ($this->chain === 'robinhood') return $path;
        return $path . (str_contains($path, '?') ? '&' : '?') . 'chain=' . rawurlencode($this->chain);
    }
    private function withChainBody(array $body): array
    {
        if ($this->chain !== 'robinhood' && !isset($body['chain'])) $body['chain'] = $this->chain;
        return $body;
    }
    private static function query(array $params): string
    {
        $p = array_filter($params, static fn($v) => $v !== null);
        return $p === [] ? '' : '?' . http_build_query($p);
    }

    // ---- reads ----
    /** Live info: chains, connectivity, contracts, limits. GET /api/v1 */
    public function info(): array { return $this->call('GET', $this->withChain('/api/v1')); }
    /** Deal templates (blocks) and their fields. GET /api/v1/templates */
    public function templates(): array { return $this->call('GET', $this->withChain('/api/v1/templates')); }
    /** One agreement: status, every condition (met true/false), next transactions. Public. */
    public function agreement(mixed $id, bool $txs = false): array
    {
        return $this->call('GET', $this->withChain('/api/v1/agreements/' . rawurlencode(self::requireId('id', $id)) . ($txs ? '?txs=1' : '')));
    }
    /** Newest agreements feed (public). Params: payer, payee, status, limit (clamped 1..50). */
    public function agreements(array $params = []): array
    {
        if (isset($params['limit'])) {
            if (!is_numeric($params['limit'])) throw new TimotheiaException('bad_limit', 'limit must be an integer');
            $params['limit'] = min(50, max(1, (int)$params['limit']));
        }
        return $this->call('GET', $this->withChain('/api/v1/agreements' . self::query($params)));
    }
    /** Open actions of one agreement and who may take each. Public, read-only. */
    public function agreementNext(mixed $id, ?string $party = null): array
    {
        $path = '/api/v1/agreements/' . rawurlencode(self::requireId('id', $id)) . '/next'
            . ($party === null ? '' : '?party=' . rawurlencode(self::requireAddress('party', $party)));
        return $this->call('GET', $this->withChain($path));
    }
    /** Wallet inbox of agreement events, cursor-paged with $after. Public, read-only. */
    public function inbox(string $wallet, ?string $after = null, ?int $limit = null): array
    {
        return $this->call('GET', $this->withChain('/api/v1/inbox/' . rawurlencode(self::requireAddress('wallet', $wallet))
            . self::query(['after' => $after, 'limit' => $limit])));
    }
    /** Settlement receipt of a closed agreement. Refuses a receipt for another chain/id. */
    public function settlementReceipt(mixed $id): array
    {
        $j = $this->call('GET', '/api/v1/receipts/' . rawurlencode($this->chain) . '/' . rawurlencode(self::requireId('id', $id)));
        $r = $j['receipt'] ?? null;
        if (!is_array($r) || ($r['chain'] ?? null) !== $this->chain || (string)($r['dealId'] ?? '') !== (string)$id)
            throw new TimotheiaException('receipt_mismatch', 'the receipt is for another chain or agreement than the one you asked for');
        return $j;
    }
    /** One call before you pay: contract/counterparty check. GET /api/v1/precheck */
    public function precheck(?string $counterparty = null, ?string $contract = null): array
    {
        return $this->call('GET', '/api/v1/precheck' . self::query([
            'counterparty' => $counterparty === null ? null : self::requireAddress('counterparty', $counterparty),
            'contract' => $contract === null ? null : self::requireAddress('contract', $contract),
            'chain' => $this->chain,
        ]));
    }
    /** Is this address an official Timotheia contract on this chain? GET /api/v1/verify */
    public function verifyContract(string $address): array
    {
        return $this->call('GET', '/api/v1/verify' . self::query([
            'address' => self::requireAddress('address', $address), 'chain' => $this->chain,
        ]));
    }

    // ---- plans (preview only: dryRun, nothing recorded, nothing sent) ----
    /**
     * Plan a deal from a template and preview its exact steps.
     * POST /api/v1/templates with dryRun:true. Required per template, e.g.
     * arbiter_escrow: payer, payee, arbiter, asset, amount, terms.
     */
    public function planDeal(string $template, array $params): array
    {
        $params['template'] = self::requireTemplate($template);
        $params = $this->validatePlanFields($params);
        $params['dryRun'] = true;
        $j = $this->call('POST', '/api/v1/templates', $this->withChainBody($params));
        self::requireSteps($j);
        return $j;
    }
    /** Preview a raw agreement (conditions form). POST /api/v1/agreements with dryRun:true. */
    public function previewAgreement(array $params): array
    {
        $params = $this->validatePlanFields($params);
        $params['dryRun'] = true;
        $j = $this->call('POST', '/api/v1/agreements', $this->withChainBody($params));
        self::requireSteps($j);
        return $j;
    }
    /** Preflight any create/plan route without side effects. Path must be /api/v1/... */
    public function dryRun(string $path, array $body = []): array
    {
        if (!preg_match('#^/api/v1/[a-z0-9/-]+$#', $path))
            throw new TimotheiaException('bad_path', 'path must be a Timotheia create or plan route such as /api/v1/agreements');
        $body['dryRun'] = true;
        return $this->call('POST', $path, $this->withChainBody($body));
    }
    private function validatePlanFields(array $b): array
    {
        foreach (['payer', 'payee', 'arbiter', 'buyer', 'seller', 'sellerPayout', 'buyerReceive'] as $f)
            if (isset($b[$f])) $b[$f] = self::requireAddress($f, $b[$f]);
        if (isset($b['amount']))
            $b['amount'] = self::requireAmount('amount', $b['amount'], ($b['template'] ?? null) === 'split_payment' ? 6 : 18);
        foreach (['payAmount', 'sellAmount'] as $f)
            if (isset($b[$f])) $b[$f] = self::requireAmount($f, $b[$f]);
        if (isset($b['chain'])) $b['chain'] = self::normChain((string)$b['chain']);
        $payer = $b['payer'] ?? $b['buyer'] ?? null;
        $payee = $b['payee'] ?? $b['seller'] ?? null;
        if ($payer !== null && $payee !== null && strcasecmp((string)$payer, (string)$payee) === 0)
            throw new TimotheiaException('bad_parties', 'payer and payee must be different wallets (no self-deals)');
        return $b;
    }
    private static function requireSteps(array $j): void
    {
        $steps = $j['steps'] ?? null;
        if (!is_array($steps) || $steps === [])
            throw new TimotheiaException('bad_plan', 'plan answer carries no steps; refusing to treat it as a preview');
        foreach ($steps as $s) {
            $tx = is_array($s) ? ($s['transaction'] ?? null) : null;
            if (!is_array($tx) || !isset($tx['to'], $tx['data']))
                throw new TimotheiaException('bad_plan', 'a plan step is missing its transaction to/data');
        }
    }
}
