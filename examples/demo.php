<?php
declare(strict_types=1);
// Live read + plan preview against api.timotheia.com. Sends nothing on-chain.
require __DIR__ . '/../src/TimotheiaException.php';
require __DIR__ . '/../src/TimotheiaClient.php';
use Timotheia\TimotheiaClient;

$t = new TimotheiaClient('base');
echo 'templates: ' . count($t->templates()['templates']) . "\n";
$plan = $t->planDeal('arbiter_escrow', [
    'payer' => '0x1111111111111111111111111111111111111111',
    'payee' => '0x2222222222222222222222222222222222222222',
    'arbiter' => '0x3333333333333333333333333333333333333333',
    'asset' => 'usdc', 'amount' => '5', 'terms' => 'Deliver the report',
]);
echo "plan chain={$plan['chain']} steps=" . count($plan['steps']) . "\n";
