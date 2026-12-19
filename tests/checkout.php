<?php
// Standalone fixtures for reservation, duplicate events and order handoff.
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
require dirname(__DIR__).'/opencryptopay/payments.php';
require dirname(__DIR__).'/opencryptopay/invoices.php';

function check(bool $ok, string $name): void {
    if (!$ok) throw new RuntimeException($name);
    echo "PASS $name\n";
}
function is_wp_error($data){return false;}
function wp_remote_retrieve_response_code($r){return 200;}
function wp_remote_retrieve_body($r){return json_encode($r);}
function wp_safe_remote_get($url,$opts){
    global $address;
    if (str_contains($url,'coingecko')) return ['bitcoin'=>['usd'=>100000,'last_updated_at'=>time()]];
    if (str_ends_with($url,'height')) return 101;
    if (str_ends_with($url,'txs')) return [[
        'txid'=>str_repeat('a',64),
        'status'=>['confirmed'=>true,'block_time'=>time(),'block_height'=>100],
        'vout'=>[['scriptpubkey_address'=>$address,'value'=>5000]]
    ]];
    throw new RuntimeException('Unexpected provider');
}
function wc_get_order($id){global $order; return $order;}
function wc_get_logger(){return new class { function warning(...$args){} };}
$order = new class {
    public int $calls=0;
    function get_currency(){return 'USD';}
    function get_payment_method(){return 'opencryptopay';}
    function has_status($s){return $s==='on-hold';}
    function get_total(){return '5.00';}
    function update_meta_data(...$args){}
    function save(){}
    function payment_complete($hash){$this->calls++; return true;}
};
$wpdb = new class {
    public $prefix='test_';
    public $data=[];
    function prepare($sql,...$args){return [$sql,$args];}
    function get_row($q){return $this->data[$q[1][0]]??null;}
    function get_results($q){return array_values($this->data);}
    function update(...$args){}
    function query($q){
        [$sql,$args]=$q;
        if (str_starts_with($sql,'INSERT')) {
            [$order_id,$coin,$address,$cents,$units,$starts,$expires]=$args;
            foreach ($this->data as $row) if ($row->address===$address) return 0;
            $tx=null;
            $this->data[$order_id]=(object)compact('order_id','coin','address','cents','units','starts','expires','tx');
            return 1;
        }
        if (!str_contains($sql,'AND tx IS NULL')) throw new RuntimeException('Missing claim guard');
        [$hash,$id]=$args;
        foreach ($this->data as $row) if ($row->tx===$hash) return 0;
        $this->data[$id]->tx=$hash;
        return 1;
    }
};
$address='1'.str_repeat('A',30);
$q=OpenCryptoPay\issue(10,500,'btc',[$address]);
check($q->units==='5000','checkout quote');
check(OpenCryptoPay\issue(10,500,'btc',[])===$q,'idempotent retry');
try {
    OpenCryptoPay\issue(11,500,'btc',[$address]);
    throw new LogicException('Accepted reserved address');
} catch (RuntimeException $e) {check(true,'address pool exhaustion');}
OpenCryptoPay\reconcile();
OpenCryptoPay\reconcile();
check($order->calls===1 && $q->tx===str_repeat('a',64),'single delivery');
$address='1'.str_repeat('B',30);
$q2=OpenCryptoPay\issue(11,500,'btc',[$address]);
OpenCryptoPay\reconcile();
check($order->calls===1 && $q2->tx===null,'transaction cannot settle two orders');
