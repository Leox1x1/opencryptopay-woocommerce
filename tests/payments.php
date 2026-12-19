<?php
namespace OpenCryptoPay;
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
define('OCP_ETHERSCAN_KEY', 'fixture');
require dirname(__DIR__).'/opencryptopay/payments.php';
require dirname(__DIR__).'/opencryptopay/invoices.php';

function check(bool $ok, string $name): void {
    if (!$ok) throw new \RuntimeException($name);
    echo "PASS $name\n";
}

check(cents('5.4') === 540 && cents('0.01') === 1, 'USD cents');
check(quote_units(500,100000000000,8) === '5000', 'satoshis');
check(quote_units(100,3000000,18) === '333333333333333334', 'wei rounding');
check(display_amount('5',6) === '0.000005', 'decimal formatting');
try { quote_units(100,0,8); throw new \RuntimeException(); } catch (\InvalidArgumentException $e) { check(true,'reject zero price'); }

$hash = str_repeat('b',64);
$q = (object)['coin'=>'btc','address'=>'fixture','starts'=>time()-60,'expires'=>time()+100,'units'=>'5000','cents'=>500];
$tx = ['txid'=>$hash,'status'=>['block_height'=>100,'block_time'=>time()-1,'confirmed'=>true],
       'vout'=>[['scriptpubkey_address'=>'fixture','value'=>5000]]];
$read = static function ($url) use (&$tx) { return str_ends_with($url,'height') ? 101 : [$tx]; };
check(observe($q,$read) === $hash,'confirmed bitcoin');
$q->coin='ltc';
check(observe($q,$read) === null,'insufficient confirmations');
$tx['status']['block_height']=96;
check(observe($q,$read) === $hash,'confirmed litecoin');
foreach ([4999,5001] as $v) {
    $tx['vout'][0]['value']=$v;
    check(observe($q,$read) === null,'amount mismatch '.$v);
}
$tx['vout'][0]['value']=5000;
$tx['status']['block_time']=time()-200;
check(observe($q,$read) === null,'old transfer');
foreach (['bch','doge'] as $coin) {
    $q->coin=$coin;
    $data=['address'=>'fixture','transactions'=>[['txid'=>$hash,'blockTime'=>time()-1,'confirmations'=>20,
           'vout'=>[['addresses'=>['fixture'],'value'=>'5000']]]]];
    check(observe($q,fn()=>$data) === $hash, $coin);
}
$q->coin='eth';
$eth=['status'=>'1','result'=>[['hash'=>'0x'.$hash,'to'=>'fixture','isError'=>'0','txreceipt_status'=>'0','value'=>'5000','timeStamp'=>time()-1,'confirmations'=>'12']]];
check(observe($q,fn()=>$eth) === null,'failed Ethereum receipt');
$eth['result'][0]['txreceipt_status']='1';
check(observe($q,fn()=>$eth) === '0x'.$hash,'successful Ethereum receipt');
$q->coin='usdt_trc20';
$tron=['success'=>true,'data'=>[['type'=>'Transfer','to'=>'fixture','transaction_id'=>$hash,'value'=>'5000','block_timestamp'=>time()*1000,
        'token_info'=>['address'=>USDT,'decimals'=>6]]]];
check(observe($q,fn($url)=>str_contains($url,'only_confirmed=true')?$tron:[]) === $hash,'confirmed TRC20 transfer');
$tron['data'][0]['token_info']['address']='fake';
check(observe($q,fn()=>$tron) === null,'wrong token contract');
$order = new class {
    public string $state='on-hold';
    function get_total(){return '5.00';}
    function get_currency(){return 'USD';}
    function get_payment_method(){return 'opencryptopay';}
    function has_status($value){return $this->state === $value;}
};
check(eligible($order,$q),'order matches');
$order->state='cancelled';
check(!eligible($order,$q),'cancelled order');
$order->state='on-hold';
$q->cents=501;
check(!eligible($order,$q),'order total changed');
