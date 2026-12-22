<?php
// namespace needed for magento2!
namespace Ltc\Komfortkasse\Helper;

// require_once is not allowed, classes are loaded in index.php
// require_once 'KomfortkasseConfig.php';
// require_once 'KomfortkasseOrder.php';

/**
 * Komfortkasse
 * Main Class, multi-shop
 */
class Komfortkasse
{
    const PLUGIN_VER = '1.10.1';
    const MAXLEN_SSL = 117;
    const LEN_MCRYPT = 16;


    /**
     * Read orders.
     *
     * @return void
     */
    public static function readorders()
    {
        return Komfortkasse::read(false);

    }

    // end readorders()


    /**
     * Read refunds.
     *
     * @return void
     */
    public static function readrefunds()
    {
        return Komfortkasse::read(true);

    }

    // end readrefunds()


    /**
     * Read orders/refunds.
     *
     * @param bool $refunds if refunds should be read.
     *
     * @return void
     */
    public static function read($refunds)
    {

        if (!KomfortkasseConfig::getConfig(KomfortkasseConfig::activate_export)) {
            return;
        }

        if (Komfortkasse::check() === false) {
            return;
        }

        // Schritt 1: alle IDs ausgeben.
        $param = KomfortkasseConfig::getRequestParameter('o');
        $param = Komfortkasse::kkdecrypt($param);

        if ($param === 'all') {
            $o = '';
            if ($refunds === true) {
                $ids = KomfortkasseOrder::getRefundIDs();
            } else {
                $ids = KomfortkasseOrder::getOpenIDs();
            }

            foreach ($ids as $id) {
                $o = $o . Komfortkasse::kk_csv($id);
            }

            return KomfortkasseConfig::output(Komfortkasse::kkencrypt($o));
        } else {
            $o = '';
            $ex = explode(';', $param);
            foreach ($ex as $id) {
                $id = trim($id);
                // Schritt 2: details pro auftrag ausgeben.
                if ($refunds === true) {
                    $order = KomfortkasseOrder::getRefund($id);
                } else {
                    $order = KomfortkasseOrder::getOrder($id);
                    if (!$order) {
                        continue;
                    }
                    if ($order['payment_method'])
                        $order['type'] = self::getOrderType($order);
                }

                if (!$order) {
                    continue;
                }

                $o = $o . http_build_query($order);
                $o = $o . "\n";
            }

            $cry = Komfortkasse::kkencrypt($o);
            if ($cry === false) {
                return KomfortkasseConfig::output(Komfortkasse::kkcrypterror());
            } else {
                return KomfortkasseConfig::output($cry);
            }
        }
        // end if
    }

    // end read()


    /**
     * Test.
     *
     * @return void
     */
    public static function test()
    {
        if (Komfortkasse::check() === false) {
            return;
        }

        $dec = Komfortkasse::kkdecrypt(KomfortkasseConfig::getRequestParameter('test'));

        $enc = Komfortkasse::kkencrypt($dec);

        return KomfortkasseConfig::output($enc);

    }

    // end test()


    /**
     * Init.
     *
     * Connects the shop with Komfortkasse. New connection data is accepted only with a valid one-time pairing
     * token, which is created in the shop admin (Controller/Adminhtml/Connect/Index.php). Without a token, only the
     * stored access code is accepted. Error messages contain neither stored nor given values.
     *
     * @return void
     */
    public static function init()
    {
        $ret = '';

        $ret .= 'connection:connectionsuccess|';

        $ret .= 'accesskey:';
        $hashed = hash('md5', KomfortkasseConfig::getRequestParameter('accesscode'));
        $token = KomfortkasseConfig::getRequestParameter('pairingtoken');

        // All checks come before anything is stored.
        if ($token !== '') {
            $error = KomfortkasseConfig::isPairingTokenValid($token) ? null : 'Pairing token invalid or expired!';
        } else {
            $error = Komfortkasse::checkInitWithoutToken($hashed);
        }
        if ($error === null && !hash_equals($hashed, KomfortkasseConfig::getRequestParameter('accesscode_hash'))) {
            $error = 'MD5 Hashes do not match!';
        }
        if ($error === null && $token !== '' && !KomfortkasseConfig::consumePairingToken($token)) {
            // used by another request in the meantime
            $error = 'Pairing token invalid or expired!';
        }
        if ($error !== null) {
            return KomfortkasseConfig::output($ret . $error);
        }

        // Set access code.
        if ($token !== '') {
            KomfortkasseConfig::clearConnectionOverrides();
        }
        KomfortkasseConfig::setConfig(KomfortkasseConfig::accesscode, $hashed);
        $ret .= ('accesskeysuccess|');
        if ($token !== '') {
            // proves to Komfortkasse that the token has been checked (older versions ignore it)
            $ret .= ('pairingtoken:pairingtokensuccess|');
        }

        $ret .= ('apikey:');
        // Set API key.
        $apikey = KomfortkasseConfig::getRequestParameter('apikey');
        $currentApikey = KomfortkasseConfig::getConfig(KomfortkasseConfig::apikey);
        if ($token === '' && KomfortkasseConfig::hasValue($currentApikey) && $currentApikey !== $apikey) {
            $ret .= ('API Key already set!');
            return KomfortkasseConfig::output($ret);
        }

        KomfortkasseConfig::setConfig(KomfortkasseConfig::apikey, $apikey);
        $ret .= ('apikeysuccess|');

        $ret .= ('encryption:');
        $encryptionstring = null;
        // Look for openssl encryption.

        if (extension_loaded('openssl') === true) {

            // Look for public&privatekey encryption.
            $kpriv = KomfortkasseConfig::getRequestParameter('privateKey');
            $kpub = KomfortkasseConfig::getRequestParameter('publicKey');
            KomfortkasseConfig::setConfig(KomfortkasseConfig::privatekey, $kpriv);
            KomfortkasseConfig::setConfig(KomfortkasseConfig::publickey, $kpub);

            // Try with rsa.
            $crypttest = KomfortkasseConfig::getRequestParameter('testSSLEnc');
            $decrypt = Komfortkasse::kkdecrypt($crypttest, 'openssl');
            if ($decrypt === 'Can you hear me?') {
                $encryptionstring = 'openssl#' . OPENSSL_VERSION_TEXT . '#' . OPENSSL_VERSION_NUMBER . '|';
                KomfortkasseConfig::setConfig(KomfortkasseConfig::encryption, 'openssl');
            }
        }

        if (!$encryptionstring && extension_loaded('mcrypt') === true) {
            // Look for mcrypt encryption.
            $sec = KomfortkasseConfig::getRequestParameter('mCryptSecretKey');
            $iv = KomfortkasseConfig::getRequestParameter('mCryptIV');
            KomfortkasseConfig::setConfig(KomfortkasseConfig::privatekey, $sec);
            KomfortkasseConfig::setConfig(KomfortkasseConfig::publickey, $iv);

            // Try with mcrypt.
            $crypttest = KomfortkasseConfig::getRequestParameter('testMCryptEnc');
            $decrypt = Komfortkasse::kkdecrypt($crypttest, 'mcrypt');
            if ($decrypt === 'Can you hear me?') {
                $encryptionstring = 'mcrypt|';
                KomfortkasseConfig::setConfig(KomfortkasseConfig::encryption, 'mcrypt');
            }
        }

        // Fallback: base64.
        if (!$encryptionstring) {
            // Try with base64 encoding.
            $crypttest = KomfortkasseConfig::getRequestParameter('testBase64Enc');
            $decrypt = Komfortkasse::kkdecrypt($crypttest, 'base64');
            if ($decrypt === 'Can you hear me?') {
                $encryptionstring = 'base64|';
                KomfortkasseConfig::setConfig(KomfortkasseConfig::encryption, 'base64');
            }
        }

        if (!$encryptionstring) {
            $encryptionstring = 'ERROR:no encryption possible|';
        }

        $ret .= ($encryptionstring);

        $ret .= ('decryptiontest:');
        $decrypt = Komfortkasse::kkdecrypt($crypttest, KomfortkasseConfig::getConfig(KomfortkasseConfig::encryption));
        if ($decrypt === 'Can you hear me?') {
            $ret .= ('ok');
        } else {
            $ret .= (Komfortkasse::kkcrypterror());
        }

        $ret .= ('|encryptiontest:');
        $encrypt = Komfortkasse::kkencrypt('Yes, I see you!', KomfortkasseConfig::getConfig(KomfortkasseConfig::encryption));
        if ($encrypt !== false) {
            $ret .= ($encrypt);
        } else {
            $ret .= (Komfortkasse::kkcrypterror());
        }

        return KomfortkasseConfig::output($ret);
    }

    // end init()


    /**
     * Check an init call without pairing token: only the stored access code is accepted.
     *
     * @param string $hashed Hashed access code from the request
     *
     * @return string|null error message, null if accepted
     */
    private static function checkInitWithoutToken($hashed)
    {
        if (!KomfortkasseConfig::hasAccessCode()) {
            return 'Pairing token missing!';
        }

        $current = KomfortkasseConfig::getConfig(KomfortkasseConfig::accesscode);
        if (!KomfortkasseConfig::hasValue($current) || !hash_equals((string) $current, $hashed)) {
            return 'Access Code already set!';
        }

        // The code of a single store view must not replace a different one in the default scope.
        if (KomfortkasseConfig::hasOtherDefaultAccessCode($hashed)) {
            return 'Access Code already set!';
        }

        return null;
    }

    // end checkInitWithoutToken()


    /**
     * Update orders.
     *
     * @return void
     */
    public static function updateorders()
    {
        return Komfortkasse::update(false);

    }

    // end updateorders()


    /**
     * Update refunds.
     *
     * @return void
     */
    public static function updaterefunds()
    {
        return Komfortkasse::update(true);

    }

    // end updaterefunds()


    /**
     * Update refunds or order.
     *
     * @param bool $refunds if refunds should be updated.
     *
     * @return void
     */
    public static function update($refunds)
    {
        if (!KomfortkasseConfig::getConfig(KomfortkasseConfig::activate_update)) {
            return;
        }

        if (Komfortkasse::check() === false) {
            return;
        }

        $param = KomfortkasseConfig::getRequestParameter('o');
        $param = Komfortkasse::kkdecrypt($param);

        if ($refunds === false) {
            $openids = KomfortkasseOrder::getOpenIDs();
        }

        $o = '';
        $lines = explode("\n", $param);

        foreach ($lines as $line) {
            $col = explode(';', $line);

            $count = Komfortkasse::mycount($col);
            $id = trim($col [0]);
            if ($count > 1) {
                $status = trim($col [1]);
            } else {
                $status = null;
            }

            if ($count > 2) {
                $callbackid = trim($col [2]);
            } else {
                $callbackid = null;
            }

            if (empty($id) === true || empty($status) === true) {
                continue;
            }

            if ($refunds === true) {
                KomfortkasseOrder::updateRefund($id, $status, $callbackid);
            } else {

                $order = KomfortkasseOrder::getOrder($id);
                if (!$order) {
                    continue;
                }
                if ($id != $order ['number']) {
                    continue;
                }

                $newstatus = Komfortkasse::getNewStatus($status, $order);
                if (empty($newstatus) === true) {
                    continue;
                }

                // only update if order status update is necessary (dont update if order has been updated manually)
                if ($order['status'] == $newstatus) {
                    $o = $o . Komfortkasse::kk_csv($id);
                    continue;
                }

                // dont update if order is no longer relevant (will be marked as DISAPPEARED later on)
                $updateOk = in_array($order ['number'], $openids);
                if ($updateOk === false) {
                    // setting from CANCELLED to PAID is allowed if not open
                    if ($status == 'PAID' && $order['status'] == Komfortkasse::getNewStatus('CANCELLED', $order))
                        $updateOk = true;
                }
                if ($updateOk === false)
                    continue;

                KomfortkasseOrder::updateOrder($order, $newstatus, $callbackid);
            }

            $o = $o . Komfortkasse::kk_csv($id);
        } // end foreach

        $cry = Komfortkasse::kkencrypt($o);
        if ($cry === false) {
            return KomfortkasseConfig::output(Komfortkasse::kkcrypterror());
        } else {
            return KomfortkasseConfig::output($cry);
        }

    }

    // end update()

    private static function isOpen($order)
    {
        $status = '';
        switch ($order ['type']) {
            case 'PREPAYMENT' :
                $status = KomfortkasseConfig::getConfig(KomfortkasseConfig::status_open, $order);
                break;
            case 'INVOICE' :
                $status = KomfortkasseConfig::getConfig(KomfortkasseConfig::status_open_invoice, $order);
                break;
            case 'COD' :
                $status = KomfortkasseConfig::getConfig(KomfortkasseConfig::status_open_cod, $order);
                break;
            default:
                return false;
        }

        return in_array($order['status'], explode(',', trim(str_replace('"', '', $status))));
    }

    /**
     * Notify order.
     *
     * @param unknown $id Order ID
     *
     * @return void
     */
    public static function notifyorder($id)
    {
        KomfortkasseConfig::log('notifyorder BEGIN');
        if (!KomfortkasseConfig::getConfig(KomfortkasseConfig::activate_export)) {
            KomfortkasseConfig::log('notifyorder END: global config not active');
            return;
        }

        $order = KomfortkasseOrder::getOrder($id);
        if (!$order) {
            return;
        }
        $order['type'] = self::getOrderType($order);
        if (!$order['type'])
            return;
        if (!KomfortkasseConfig::getConfig(KomfortkasseConfig::activate_export, $order)) {
            KomfortkasseConfig::log('notifyorder END: order config not active');
            return;
        }
        // See if order is relevant.
        if (!self::isOpen($order)) {
            KomfortkasseConfig::log('notifyorder END: order not open');
            return;
        }

        // Without the https stream wrapper (no openssl extension) skip the notification
        // instead of falling back to plain HTTP; Komfortkasse still picks the order up
        // on its regular sync.
        if (!in_array('https', stream_get_wrappers())) {
            KomfortkasseConfig::log('notifyorder END: no https stream wrapper');
            return;
        }

        $queryRaw = http_build_query($order);

        $queryEnc = Komfortkasse::kkencrypt($queryRaw);
        if ($queryEnc === false) {
            KomfortkasseConfig::log('notifyorder END: encryption failed');
            return;
        }

        $query = http_build_query(array ('q' => $queryEnc,'hash' => KomfortkasseConfig::getConfig(KomfortkasseConfig::accesscode, $order),'key' => KomfortkasseConfig::getConfig(KomfortkasseConfig::apikey, $order)
        ));

        // no redirects: a 307/308 would resend the POST body (incl. API key) elsewhere
        $contextData = array ('method' => 'POST','timeout' => 2,'follow_location' => 0,'header' => "Content-Type: application/x-www-form-urlencoded\r\n". "Connection: close\r\n" . 'Content-Length: ' . strlen($query) . "\r\n",'content' => $query
        );

        $sslData = array ('verify_peer' => true,'verify_peer_name' => true,'peer_name' => 'ssl.komfortkasse.eu'
        );

        $context = stream_context_create(array ('http' => $contextData,'ssl' => $sslData
        ));

        // Runs inside the order save transaction: a failed request must never surface as an
        // exception, or the order save is rolled back. Magento turns the warning of a failed
        // request into an exception, which is caught here.
        try {
            $result = file_get_contents('https://ssl.komfortkasse.eu/api/shop/neworder.jsf', false, $context);
        } catch (\Throwable $e) {
            $result = false;
        }
        KomfortkasseConfig::log('notifyorder END: ' . ($result === false ? 'request failed' : 'sent'));
    }

    // end notifyorder()


    /**
     * Info.
     *
     * @return void
     */
    public static function info()
    {
        if (Komfortkasse::check() === false) {
            return;
        }

        $version = KomfortkasseConfig::getVersion();

        $o = '';
        $o = $o . Komfortkasse::kk_csv($version);
        $o = $o . Komfortkasse::kk_csv(Komfortkasse::PLUGIN_VER);

        $cry = Komfortkasse::kkencrypt($o);
        if ($cry === false) {
            return KomfortkasseConfig::output(Komfortkasse::kkcrypterror());
        } else {
            return KomfortkasseConfig::output($cry);
        }

    }

    // end info()


    /**
     * Retrieve new status.
     *
     * @param unknown $status Status
     *
     * @return mixed
     */
    protected static function getNewStatus($status, $order)
    {

        $orderType = self::getOrderType($order);

        switch ($orderType) {
            case 'PREPAYMENT' :
                switch ($status) {
                    case 'PAID' :
                        return KomfortkasseConfig::getConfig(KomfortkasseConfig::status_paid, $order);
                    case 'CANCELLED' :
                        return KomfortkasseConfig::getConfig(KomfortkasseConfig::status_cancelled, $order);
                }
                return null;
            case 'INVOICE' :
                switch ($status) {
                    case 'PAID' :
                        return KomfortkasseConfig::getConfig(KomfortkasseConfig::status_paid_invoice, $order);
                    case 'CANCELLED' :
                        return KomfortkasseConfig::getConfig(KomfortkasseConfig::status_cancelled_invoice, $order);
                }
                return null;
            case 'COD' :
                switch ($status) {
                    case 'PAID' :
                        return KomfortkasseConfig::getConfig(KomfortkasseConfig::status_paid_cod, $order);
                    case 'CANCELLED' :
                        return KomfortkasseConfig::getConfig(KomfortkasseConfig::status_cancelled_cod, $order);
                }
                return null;
        }

    }

    // end getNewStatus()


    /**
     * Check.
     *
     * @return boolean
     */
    public static function check()
    {
        $ac = KomfortkasseConfig::getRequestParameter('accesscode');
        if (!is_string($ac) || $ac === '') {
            return false;
        }

        return hash_equals((string) KomfortkasseConfig::getConfig(KomfortkasseConfig::accesscode), hash('md5', $ac));

    }

    // end check()


    /**
     * Encrypt.
     *
     * @param string $s String to encrypt
     * @param string $encryption encryption method
     * @param string $keystring key string
     *
     * @return mixed
     *
     */
    protected static function kkencrypt($s, $encryption = null, $keystring = null)
    {
        if (!$encryption) {
            $encryption = KomfortkasseConfig::getConfig(KomfortkasseConfig::encryption);
        }
        if (!$keystring) {
            $keystring = KomfortkasseConfig::getConfig(KomfortkasseConfig::publickey);
        }
        if ($s === '') {
            return '';
        }

        switch ($encryption) {
            case 'openssl' :
                return Komfortkasse::kkencrypt_openssl($s, $keystring);
            case 'mcrypt' :
                return Komfortkasse::kkencrypt_mcrypt($s);
            case 'base64' :
                return Komfortkasse::kkencrypt_base64($s);
        }

    }

    // end kkencrypt()


    /**
     * Decrypt.
     *
     *
     * @param string $s String to decrypt
     * @param string $encryption encryption method
     * @param string $keystring key string
     *
     * @return Ambigous <boolean, string>|string
     */
    public static function kkdecrypt($s, $encryption = null, $keystring = null)
    {
        if (!$encryption) {
            $encryption = KomfortkasseConfig::getConfig(KomfortkasseConfig::encryption);
        }
        if (!$keystring) {
            $keystring = KomfortkasseConfig::getConfig(KomfortkasseConfig::privatekey);
        }
        if ($s === '') {
            return '';
        }

        switch ($encryption) {
            case 'openssl' :
                return Komfortkasse::kkdecrypt_openssl($s, $keystring);
            case 'mcrypt' :
                return Komfortkasse::kkdecrypt_mcrypt($s);
            case 'base64' :
                return Komfortkasse::kkdecrypt_base64($s);
        }

    }

    // end kkdecrypt()


    /**
     * Show encryption/decryption error.
     *
     * @param string $encryption encryption method
     *
     * @return mixed
     */
    protected static function kkcrypterror($encryption = null)
    {
        if (!$encryption) {
            $encryption = KomfortkasseConfig::getConfig(KomfortkasseConfig::encryption);
        }

        switch ($encryption) {
            case 'openssl' :
                return str_replace(':', ';', openssl_error_string());
        }

    }

    // end kkcrypterror()


    /**
     * Encrypt with base 64.
     *
     * @param string $s String to encrypt
     *
     * @return string decrypted string
     */
    protected static function kkencrypt_base64($s)
    {
        return Komfortkasse::mybase64_encode($s);

    }

    // end kkencrypt_base64()


    /**
     * Decrypt with base 64.
     *
     * @param string $s String to decrypt
     *
     * @return string decrypted string
     */
    protected static function kkdecrypt_base64($s)
    {
        return Komfortkasse::mybase64_decode($s);

    }

    // end kkdecrypt_base64()


    /**
     * Encrypt with mcrypt.
     *
     * @param string $s String to encrypt
     *
     * @return string decrypted string
     */
    protected static function kkencrypt_mcrypt($s)
    {
        $key = KomfortkasseConfig::getConfig(KomfortkasseConfig::privatekey);
        $iv = KomfortkasseConfig::getConfig(KomfortkasseConfig::publickey);
        $td = call_user_func('mcrypt_module_open', 'rijndael-128', ' ', 'cbc', $iv);
        $init = call_user_func('mcrypt_generic_init', $td, $key, $iv);

        $padlen = ((strlen($s) + Komfortkasse::LEN_MCRYPT) % Komfortkasse::LEN_MCRYPT);
        $s = str_pad($s, (strlen($s) + $padlen), ' ');
        $encrypted = call_user_func('mcrypt_generic', $td, $s);

        call_user_func('mcrypt_generic_deinit', $td);
        call_user_func('mcrypt_module_close', $td);

        return Komfortkasse::mybase64_encode($encrypted);

    }

    // end kkencrypt_mcrypt()


    /**
     * Encrypt with open ssl.
     *
     * @param string $s String to encrypt
     * @param string $keystring Key string
     *
     * @return string decrypted string
     */
    protected static function kkencrypt_openssl($s, $keystring)
    {
        $ret = '';

        $pubkey = "-----BEGIN PUBLIC KEY-----\n" . chunk_split($keystring, 64, "\n") . "-----END PUBLIC KEY-----\n";
        $key = openssl_get_publickey($pubkey);
        if ($key === false) {
            return false;
        }

        do {
            $current = substr($s, 0, Komfortkasse::MAXLEN_SSL);
            $s = substr($s, Komfortkasse::MAXLEN_SSL);
            if (openssl_public_encrypt($current, $encrypted, $key) === false) {
                return false;
            }

            $ret = $ret . "\n" . Komfortkasse::mybase64_encode($encrypted);
        } while ($s);

        return $ret;

    }

    // end kkencrypt_openssl()


    /**
     * Decrypt with open ssl.
     *
     * @param string $s String to decrypt
     * @param string $keystring Key string
     *
     * @return string decrypted string
     */
    protected static function kkdecrypt_openssl($s, $keystring)
    {
        $ret = '';

        $privkey = "-----BEGIN RSA PRIVATE KEY-----\n" . chunk_split($keystring, 64, "\n") . "-----END RSA PRIVATE KEY-----\n";
        $key = openssl_get_privatekey($privkey);
        if ($key === false) {
            return false;
        }

        $parts = explode("\n", $s);
        foreach ($parts as $part) {
            if ($part) {
                if (openssl_private_decrypt(Komfortkasse::mybase64_decode($part), $decrypted, $key) === false) {
                    return false;
                }
                $ret = $ret . $decrypted;
            }
        }

        return $ret;

    }

    // end kkdecrypt_openssl()


    /**
     * Decrypt with mcrypt.
     *
     * @param string $s String to decrypt
     *
     * @return string decrypted string
     */
    protected static function kkdecrypt_mcrypt($s)
    {
        $key = KomfortkasseConfig::getConfig(KomfortkasseConfig::privatekey);
        $iv = KomfortkasseConfig::getConfig(KomfortkasseConfig::publickey);
        $td = call_user_func('mcrypt_module_open', 'rijndael-128', ' ', 'cbc', $iv);
        $init = call_user_func('mcrypt_generic_init', $td, $key, $iv);

        $ret = '';

        $parts = explode("\n", $s);
        foreach ($parts as $part) {
            if ($part) {
                $decrypted = call_user_func('mdecrypt_generic', $td, Komfortkasse::mybase64_decode($part));
                $ret = $ret . trim($decrypted);
            }
        }

        call_user_func('mcrypt_generic_deinit', $td);
        call_user_func('mcrypt_module_close', $td);
        return $ret;

    }

    // end kkdecrypt_mcrypt()


    /**
     * Output CSV.
     *
     * @param string $s String to output
     *
     * @return string CSV
     */
    protected static function kk_csv($s)
    {
        $s = mb_convert_encoding($s, "UTF-8", mb_detect_encoding($s));
        return '"' . str_replace('"', '', str_replace(';', ',', $s)) . '";';

    }

    // end kk_csv()


    /**
     * Count
     *
     * @param array $array Arrays
     *
     * @return int count
     */
    protected static function mycount($array)
    {
        return count($array);

    }

    // end mycount()
    protected static function mybase64_decode($s)
    {
        return base64_decode($s);

    }

    // end mybase64_decode()
    protected static function mybase64_encode($s)
    {
        return base64_encode($s);

    }

    // end mybase64_encode()

    public static function getOrderType($order) {
        $payment_method = $order['payment_method'];
        $paycodes = preg_split('/,/', trim(str_replace('"','',KomfortkasseConfig::getConfig(KomfortkasseConfig::payment_methods, $order))));
        if (in_array($payment_method, $paycodes))
            return 'PREPAYMENT';
        $paycodes = preg_split('/,/', trim(str_replace('"','',KomfortkasseConfig::getConfig(KomfortkasseConfig::payment_methods_invoice, $order))));
        if (in_array($payment_method, $paycodes))
            return 'INVOICE';
        $paycodes = preg_split('/,/', trim(str_replace('"','',KomfortkasseConfig::getConfig(KomfortkasseConfig::payment_methods_cod, $order))));
        if (in_array($payment_method, $paycodes))
            return 'COD';
        return '';
    }

    public static function readinvoicepdf() {
        KomfortkasseOrder::getInvoicePdfPrepare();

        if (!KomfortkasseConfig::getConfig(KomfortkasseConfig::activate_export)) {
            return;
        }

        if (Komfortkasse::check() === false) {
            return;
        }

        $invoiceNumber = KomfortkasseConfig::getRequestParameter('o');
        $invoiceNumber = Komfortkasse::kkdecrypt($invoiceNumber);
        $orderNumber = KomfortkasseConfig::getRequestParameter('order_id');
        $orderNumber = Komfortkasse::kkdecrypt($orderNumber);

        return KomfortkasseOrder::getInvoicePdf($invoiceNumber, $orderNumber);

    }

    public static function readconfig()
    {
        $key = KomfortkasseConfig::getRequestParameter('confkey');

        // Only the non-sensitive Komfortkasse settings Komfortkasse reads (ShopConfiguration on the server).
        // Before, any Magento config path was accepted (the ACCESSCODE/KEY check was case-sensitive and
        // missed sales/komfortkasse/privatekey etc.); only the missing return kept the values from leaking.
        $allowed = array (
                KomfortkasseConfig::activate_export,
                KomfortkasseConfig::activate_update,
                KomfortkasseConfig::payment_methods,
                KomfortkasseConfig::status_open,
                KomfortkasseConfig::status_paid,
                KomfortkasseConfig::status_cancelled,
                KomfortkasseConfig::payment_methods_invoice,
                KomfortkasseConfig::status_open_invoice,
                KomfortkasseConfig::status_paid_invoice,
                KomfortkasseConfig::status_cancelled_invoice,
                KomfortkasseConfig::payment_methods_cod,
                KomfortkasseConfig::status_open_cod,
                KomfortkasseConfig::status_paid_cod,
                KomfortkasseConfig::status_cancelled_cod,
                KomfortkasseConfig::encryption
        );
        if (!in_array($key, $allowed, true))
            return null;

        $storeid = KomfortkasseConfig::getRequestParameter('storeid');

        $order = null;
        if ($storeid)
            $order ['store_id'] = $storeid;

        return KomfortkasseConfig::output(KomfortkasseConfig::getConfig($key, $order));
    }

}