<?php
declare(strict_types=1);
// Dependency-free test harness: mock transport, no network. Exit 1 on any failure.
require __DIR__ . '/../src/TimotheiaException.php';
require __DIR__ . '/../src/TimotheiaClient.php';
use Timotheia\TimotheiaClient;
use Timotheia\TimotheiaException;

$pass = 0; $fail = 0;
function ok(string $name, bool $cond): void {
    global $pass, $fail;
    if ($cond) { $pass++; echo "ok - $name\n"; } else { $fail++; echo "FAIL - $name\n"; }
}
function throwsCode(string $name, string $code, callable $r): void {
    try { $r(); ok("$name (expected throw)", false); }
    catch (TimotheiaException $e) { ok($name, $e->errorCode === $code); }
}
const A = '0x1111111111111111111111111111111111111111';
const B = '0x2222222222222222222222222222222222222222';
const C = '0x3333333333333333333333333333333333333333';

// validation vectors
ok('amount ok', TimotheiaClient::requireAmount('amount', '0.25') === '0.25');
throwsCode('amount zero', 'bad_amount', fn() => TimotheiaClient::requireAmount('amount', '0.00'));
throwsCode('amount negative', 'bad_amount', fn() => TimotheiaClient::requireAmount('amount', '-5'));
throwsCode('amount exponent', 'bad_amount', fn() => TimotheiaClient::requireAmount('amount', '1e3'));
throwsCode('amount too many decimals', 'bad_amount', fn() => TimotheiaClient::requireAmount('amount', '1.1234567', 6));
throwsCode('address short', 'bad_address', fn() => TimotheiaClient::requireAddress('payee', '0x1234'));
throwsCode('address zero', 'bad_address', fn() => TimotheiaClient::requireAddress('payee', '0x' . str_repeat('0', 40)));
throwsCode('chain unknown', 'bad_chain', fn() => TimotheiaClient::normChain('bitcoin'));
throwsCode('template unknown', 'bad_template', fn() => TimotheiaClient::requireTemplate('free_money'));

// mock transport capturing requests
$seen = [];
$mock = function (string $method, string $url, ?string $body) use (&$seen): array {
    $seen[] = [$method, $url, $body];
    if (str_contains($url, '/api/v1/templates') && $method === 'GET')
        return [200, '{"templates":[{"name":"arbiter_escrow"}]}'];
    if (str_contains($url, '/api/v1/agreements/7'))
        return [200, '{"id":7,"status":"open","conditions":[]}'];
    if (str_contains($url, '/api/v1/receipts/'))
        return [200, '{"receipt":{"chain":"base","dealId":7,"kind":"agreement"},"digest":"0xabc"}'];
    if ($method === 'POST')
        return [200, '{"chain":"Base","chainId":8453,"feeUsd":0,"steps":[{"name":"approve","transaction":{"to":"' . B . '","data":"0x095ea7b3","value":"0"}}]}'];
    return [404, '{"error":{"code":"not_found","message":"no such thing"}}'];
};
$t = new TimotheiaClient('base', TimotheiaClient::DEFAULT_BASE, $mock);

ok('templates read', isset($t->templates()['templates']));
ok('chain query appended', str_ends_with($seen[0][1], '/api/v1/templates?chain=base'));
ok('agreement read', $t->agreement(7)['status'] === 'open');
ok('receipt read', isset($t->settlementReceipt(7)['digest']));

$plan = $t->planDeal('arbiter_escrow', [
    'payer' => A, 'payee' => B, 'arbiter' => C, 'asset' => 'usdc', 'amount' => '5', 'terms' => 'Deliver',
]);
ok('plan steps', is_array($plan['steps']));
$sent = $seen[count($seen) - 1][2];
ok('plan sends dryRun+template+chain',
    str_contains($sent, '"dryRun":true') && str_contains($sent, '"template":"arbiter_escrow"') && str_contains($sent, '"chain":"base"'));

$prev = $t->previewAgreement([
    'payer' => A, 'payee' => B, 'asset' => 'usdc', 'amount' => '5',
    'conditions' => [['type' => 'attest', 'by' => C]],
]);
ok('preview steps', is_array($prev['steps']));

throwsCode('self-deal refused locally', 'bad_parties',
    fn() => $t->planDeal('arbiter_escrow', ['payer' => A, 'payee' => A, 'amount' => '5']));
throwsCode('dryRun bad path', 'bad_path', fn() => $t->dryRun('https://evil.example/api/v1/agreements'));
throwsCode('server error code surfaces', 'not_found', fn() => $t->info());

$empty = new TimotheiaClient('base', TimotheiaClient::DEFAULT_BASE,
    fn(string $m, string $u, ?string $b): array => [200, '{"steps":[]}']);
throwsCode('empty plan refused', 'bad_plan',
    fn() => $empty->planDeal('arbiter_escrow', ['payer' => A, 'payee' => B, 'amount' => '5']));

echo "$pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
