# Timotheia SDK — PHP port, reads and plans

Build a PHP SDK port that reads a deal and plans one with a preview.
Zero dependencies (PHP 8.1+).

```php
<?php
require 'src/TimotheiaException.php';
require 'src/TimotheiaClient.php';
use Timotheia\TimotheiaClient;

$t = new TimotheiaClient('base');
print_r($t->templates());
$plan = $t->planDeal('arbiter_escrow', [
    'payer' => '0x1111111111111111111111111111111111111111',
    'payee' => '0x2222222222222222222222222222222222222222',
    'arbiter' => '0x3333333333333333333333333333333333333333',
    'asset' => 'usdc', 'amount' => '5', 'terms' => 'Deliver the report',
]);
print_r($plan['steps']); // preview only — nothing sent
print_r($t->agreement(7));
```

Test (mock transport, no network): `php tests/run.php`

## API

| Method | Endpoint | What |
|---|---|---|
| `info()` | `GET /api/v1` | chains, connectivity, contracts, limits |
| `templates()` | `GET /api/v1/templates` | deal templates (blocks) + fields |
| `agreement(id, txs)` | `GET /api/v1/agreements/{id}` | status, conditions (met true/false), next transactions |
| `agreements(params)` | `GET /api/v1/agreements` | newest feed; payer/payee/status/limit (1..50) |
| `agreementNext(id, party)` | `GET /api/v1/agreements/{id}/next` | open actions + who may take each |
| `inbox(wallet, after, limit)` | `GET /api/v1/inbox/{wallet}` | agreement events, cursor-paged |
| `settlementReceipt(id)` | `GET /api/v1/receipts/{chain}/{id}` | closed-agreement receipt (chain/id verified) |
| `precheck(counterparty, contract)` | `GET /api/v1/precheck` | counterparty/contract check before paying |
| `verifyContract(address)` | `GET /api/v1/verify` | official-contract check |
| `planDeal(template, params)` | `POST /api/v1/templates` `dryRun:true` | plan + preview exact steps |
| `previewAgreement(params)` | `POST /api/v1/agreements` `dryRun:true` | preview raw conditions form |
| `dryRun(path, body)` | `POST /api/v1/...` `dryRun:true` | preflight any create/plan route |

## Safety / scope

Reads and plans only. There is **no wallet, no key, no signing and no send
path** in this package: a plan is a preview (`dryRun:true`, nothing recorded,
nothing sent on-chain). Local validation runs before any request: chain and
template whitelists, `0x`+40-hex non-zero addresses, decimal-string amounts
(never float/double; `split_payment` capped at 6 decimals), payer != payee,
plan answers must carry steps with `transaction.to`/`data`, receipts must
match the requested chain/id, server errors surface as a typed exception
with the server's error code. Chains: robinhood (default), base, arc,
elysium, solana. Reference surface: the Timotheia JS SDK's public reads
(`agreement`, `agreementNext`, `templates`, `dryRun`, `settlementReceipt`,
`precheck`) at https://api.timotheia.com — task JAN-097/JAN-099 family F39.
