<?php
namespace OpenCryptoPay;

defined('ABSPATH') || exit;

const ASSETS = [
    'btc' => ['bitcoin', 8, 2, 'Bitcoin', '/^(?:bc1[ac-hj-np-z02-9]{25,87}|[13][1-9A-HJ-NP-Za-km-z]{25,34})$/D'],
    'ltc' => ['litecoin', 8, 6, 'Litecoin', '/^(?:ltc1[ac-hj-np-z02-9]{25,86}|[LM][1-9A-HJ-NP-Za-km-z]{25,34})$/D'],
    'eth' => ['ethereum', 18, 12, 'Ethereum mainnet', '/^0x(?!0{40}$)[a-fA-F0-9]{40}$/D'],
    'usdt_trc20' => ['tether', 6, 1, 'USDT on TRON (TRC20)', '/^T[1-9A-HJ-NP-Za-km-z]{33}$/D'],
    'doge' => ['dogecoin', 8, 12, 'Dogecoin', '/^D[1-9A-HJ-NP-Za-km-z]{33}$/D'],
    'bch' => ['bitcoin-cash', 8, 6, 'Bitcoin Cash', '/^bitcoincash:[qp][a-z0-9]{41}$/D'],
];
const USDT = 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t';

function fetch_json(string $url, array $headers = []) {
    $result = wp_safe_remote_get($url, ['timeout'=>8, 'redirection'=>0, 'headers'=>$headers, 'limit_response_size'=>2097152]);
    if (is_wp_error($result) || wp_remote_retrieve_response_code($result) !== 200) {
        throw new \RuntimeException('Provider unavailable');
    }
    return json_decode(wp_remote_retrieve_body($result), true, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
}

function price(string $coin): int {
    $id = ASSETS[$coin][0];
    $data = fetch_json('https://api.coingecko.com/api/v3/simple/price?vs_currencies=usd&include_last_updated_at=true&ids='.$id);
    $age = time() - ($data[$id]['last_updated_at'] ?? 0);
    $usd = $data[$id]['usd'] ?? null;
    if ($age < 0 || $age > 300 || !is_numeric($usd) || $usd <= 0 || $usd > 100000000) {
        throw new \RuntimeException('Unusable price');
    }
    return (int)round($usd * 1000000);
}

function cents(string $total): int {
    if (!preg_match('/^([0-9]{1,8})(?:\.([0-9]{1,2})0*)?$/D', $total, $parts)) {
        throw new \InvalidArgumentException('Invalid USD amount');
    }
    return 100 * (int)$parts[1] + (int)str_pad($parts[2] ?? '', 2, '0');
}

// Long division avoids float comparisons and never stores wei in a PHP integer.
function quote_units(int $cents, int $rate, int $decimals): string {
    if (PHP_INT_SIZE < 8 || $cents < 1 || $cents > 9999999999 || $rate < 1 || $rate > 100000000000000 || $decimals < 1 || $decimals > 18) {
        throw new \InvalidArgumentException('Invalid quote');
    }
    $n = $cents * 10000;
    $out = (string)intdiv($n, $rate);
    for ($i = 0; $i < $decimals; ++$i) {
        $n = ($n % $rate) * 10;
        $out .= intdiv($n, $rate);
    }
    if ($n % $rate) {
        for ($i = strlen($out)-1; $i >= 0 && $out[$i] === '9'; --$i) $out[$i] = '0';
        if ($i < 0) $out = '1'.$out;
        else $out[$i] = (string)((int)$out[$i] + 1);
    }
    return ltrim($out, '0');
}

function display_amount(string $units, int $places): string {
    $digits = str_pad($units, $places + 1, '0', STR_PAD_LEFT);
    return substr($digits, 0, -$places).'.'.substr($digits, -$places);
}

function observe(object $q, ?callable $read = null): ?string {
    $read ??= __NAMESPACE__ . '\fetch_json';
    $coin = $q->coin;
    $addr = $q->address;
    $encoded = rawurlencode($addr);
    $rows = [];
    if ($coin === 'eth') {
        if (!defined('OCP_ETHERSCAN_KEY') || !OCP_ETHERSCAN_KEY) throw new \RuntimeException('Missing Etherscan key');
        $response = $read('https://api.etherscan.io/v2/api?chainid=1&module=account&action=txlist&page=1&offset=50&sort=desc&address='.$encoded.'&apikey='.rawurlencode(OCP_ETHERSCAN_KEY));
        if (($response['message'] ?? '') === 'No transactions found') return null;
        if (($response['status'] ?? '') !== '1' || !is_array($response['result'] ?? null)) throw new \RuntimeException('Etherscan unavailable');
        foreach ($response['result'] as $tx) {
            if (strtolower($tx['to'] ?? '') !== $addr || ($tx['isError'] ?? '') !== '0' || ($tx['txreceipt_status'] ?? '') !== '1') continue;
            $rows[] = [$tx['hash'], $tx['value'], $tx['timeStamp'], $tx['confirmations']];
        }
    } elseif ($coin === 'usdt_trc20') {
        $headers = defined('OCP_TRONGRID_KEY') ? ['TRON-PRO-API-KEY'=>OCP_TRONGRID_KEY] : [];
        $data = $read('https://api.trongrid.io/v1/accounts/'.$encoded.'/transactions/trc20?only_confirmed=true&only_to=true&limit=50&contract_address='.USDT, $headers);
        if (($data['success'] ?? false) !== true || !is_array($data['data'] ?? null)) throw new \RuntimeException('TronGrid unavailable');
        foreach ($data['data'] as $tx) {
            if (($tx['type'] ?? '') !== 'Transfer' || ($tx['to'] ?? '') !== $addr ||
                ($tx['token_info']['address'] ?? '') !== USDT || ($tx['token_info']['decimals'] ?? null) !== 6) continue;
            $rows[] = [$tx['transaction_id'], $tx['value'], intdiv($tx['block_timestamp'], 1000), 1];
        }
    } else {
        $hosts = ['btc'=>'blockstream.info', 'ltc'=>'litecoinspace.org', 'bch'=>'bch1.trezor.io', 'doge'=>'doge1.trezor.io'];
        $base = 'https://'.$hosts[$coin].'/api';
        $book = in_array($coin, ['bch','doge'], true);
        if ($book) {
            $data = $read($base.'/v2/address/'.$encoded.'?details=txs&pageSize=50');
            if (!isset($data['address'])) throw new \RuntimeException('Blockbook unavailable');
            $txs = $data['transactions'] ?? [];
        } else {
            $txs = $read($base.'/address/'.$encoded.'/txs');
            if (!$txs) return null;
            $tip = $read($base.'/blocks/tip/height');
            if (!is_int($tip) || $tip < 1) throw new \RuntimeException('Missing height');
        }
        if (!is_array($txs) || !array_is_list($txs)) throw new \RuntimeException('Invalid transaction list');
        foreach ($txs as $tx) {
            if (!$book && (($tx['status']['confirmed'] ?? null) !== true || !is_int($tx['status']['block_height'] ?? null) || $tx['status']['block_height'] < 1)) continue;
            $sum = 0;
            foreach ($tx['vout'] ?? [] as $output) {
                $dest = $book ? ($output['addresses'] ?? []) : [$output['scriptpubkey_address'] ?? null];
                if ($dest !== [$addr]) continue;
                $value = $output['value'] ?? null;
                if ((!is_int($value) && !is_string($value)) || !preg_match('/^\d{1,19}$/D', (string)$value) || (string)(int)$value !== (string)$value) continue 2;
                $sum += (int)$value;
                if (!is_int($sum)) continue 2;
            }
            $rows[] = [$tx['txid'], (string)$sum, $book ? $tx['blockTime'] : $tx['status']['block_time'],
                $book ? $tx['confirmations'] : $tip - $tx['status']['block_height'] + 1];
        }
    }
    $match = null;
    foreach ($rows as [$hash,$units,$timestamp,$confirmations]) {
        if (!is_string($hash) || !preg_match($coin === 'eth' ? '/^0x[a-f0-9]{64}$/iD' : '/^[a-f0-9]{64}$/iD', $hash)) continue;
        if ($units !== $q->units || !ctype_digit((string)$timestamp) || !ctype_digit((string)$confirmations)) continue;
        if ($timestamp < $q->starts || $timestamp > min(time(), $q->expires) || $confirmations < ASSETS[$coin][2]) continue;
        if ($match !== null) throw new \RuntimeException('Multiple transfers require review');
        $match = strtolower($hash);
    }
    return $match;
}
