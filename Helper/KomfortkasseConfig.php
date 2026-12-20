<?php

namespace Ltc\Komfortkasse\Helper;

/**
 * Komfortkasse
 * Config Class
 *
 * @version 1.9.5-Magento2
 */
class KomfortkasseConfig
{
    const activate_export = 'sales/komfortkasse/activate_export';
    const activate_update = 'sales/komfortkasse/activate_update';
    const payment_methods = 'sales/komfortkasse/payment_methods';
    const status_open = 'sales/komfortkasse/status_open';
    const status_paid = 'sales/komfortkasse/status_paid';
    const status_cancelled = 'sales/komfortkasse/status_cancelled';
    const payment_methods_invoice = 'sales/komfortkasse/payment_methods_invoice';
    const status_open_invoice = 'sales/komfortkasse/status_open_invoice';
    const status_paid_invoice = 'sales/komfortkasse/status_paid_invoice';
    const status_cancelled_invoice = 'sales/komfortkasse/status_cancelled_invoice';
    const payment_methods_cod = 'sales/komfortkasse/payment_methods_cod';
    const status_open_cod = 'sales/komfortkasse/status_open_cod';
    const status_paid_cod = 'sales/komfortkasse/status_paid_cod';
    const status_cancelled_cod = 'sales/komfortkasse/status_cancelled_cod';
    const encryption = 'sales/komfortkasse/encryption';
    const accesscode = 'sales/komfortkasse/accesscode';
    const apikey = 'sales/komfortkasse/apikey';
    const publickey = 'sales/komfortkasse/publickey';
    const privatekey = 'sales/komfortkasse/privatekey';

    // One-time pairing token: only its hash and the expiry time are stored (not in system.xml, not in readconfig).
    const pairingtoken_hash = 'sales/komfortkasse/pairingtoken_hash';
    const pairingtoken_expires = 'sales/komfortkasse/pairingtoken_expires';
    const PAIRINGTOKEN_LIFETIME = 3600;

    const CONNECT_URL = 'https://ssl.komfortkasse.eu/public/shop-connect';

    /**
     * Create a new one-time pairing token. It replaces an older one.
     *
     * @return string the token; only its hash is stored
     */
    public static function createPairingToken()
    {
        $token = bin2hex(random_bytes(32));
        $resource = self::getConfigResource();
        $resource->saveConfig(self::pairingtoken_expires, (string) (time() + self::PAIRINGTOKEN_LIFETIME));
        $resource->saveConfig(self::pairingtoken_hash, hash('sha256', $token));
        return $token;
    }

    // end createPairingToken()

    /**
     * Check a pairing token without using it up.
     *
     * @param string $token Token
     *
     * @return bool
     */
    public static function isPairingTokenValid($token)
    {
        $hash = self::getStoredValues(self::pairingtoken_hash, true);
        $expires = self::getStoredValues(self::pairingtoken_expires, true);
        if (!$hash || !$expires || (int) $expires [0] <= time()) {
            return false;
        }
        return hash_equals($hash [0], hash('sha256', $token));
    }

    // end isPairingTokenValid()

    /**
     * Use up a pairing token. Only one request can succeed, even if several arrive at the same time.
     *
     * @param string $token Token
     *
     * @return bool
     */
    public static function consumePairingToken($token)
    {
        if (!self::isPairingTokenValid($token)) {
            return false;
        }
        $resource = self::getConfigResource();
        $deleted = $resource->getConnection()->delete($resource->getMainTable(),
                ['path = ?' => self::pairingtoken_hash,'value = ?' => hash('sha256', $token)]);
        if ($deleted < 1) {
            return false;
        }
        $resource->deleteConfig(self::pairingtoken_expires);
        return true;
    }

    // end consumePairingToken()

    /**
     * Is an access code stored in any scope (default, website, store view)?
     *
     * @return bool
     */
    public static function hasAccessCode()
    {
        return self::hasValue(self::getConfig(self::accesscode)) || count(self::getStoredValues(self::accesscode)) > 0;
    }

    // end hasAccessCode()

    /**
     * Is a different access code stored in the default scope, which init writes to?
     *
     * @param string $hashed Hashed access code
     *
     * @return bool
     */
    public static function hasOtherDefaultAccessCode($hashed)
    {
        $stored = self::getStoredValues(self::accesscode, true);
        return $stored && !hash_equals($stored [0], $hashed);
    }

    // end hasOtherDefaultAccessCode()

    /**
     * Remove connection data of the current store view and its website, so that the default scope applies.
     * Other websites and store views keep their own values.
     *
     * @return void
     */
    public static function clearConnectionOverrides()
    {
        $store = \Magento\Framework\App\ObjectManager::getInstance()->get('\Magento\Store\Model\StoreManagerInterface')->getStore();
        $resource = self::getConfigResource();
        foreach ([self::encryption,self::accesscode,self::apikey,self::publickey,self::privatekey] as $path) {
            $resource->deleteConfig($path, \Magento\Store\Model\ScopeInterface::SCOPE_STORES, (int) $store->getId());
            $resource->deleteConfig($path, \Magento\Store\Model\ScopeInterface::SCOPE_WEBSITES, (int) $store->getWebsiteId());
        }
    }

    // end clearConnectionOverrides()

    /**
     * Is this a real value? Old versions stored 'undefined'.
     *
     * @param mixed $value Value
     *
     * @return bool
     */
    public static function hasValue($value)
    {
        return $value !== null && $value !== '' && $value !== 'undefined';
    }

    // end hasValue()

    /**
     * Read values directly from the database, past the config cache.
     *
     * @param string $path Config path
     * @param bool $defaultOnly only the default scope
     *
     * @return string[]
     */
    private static function getStoredValues($path, $defaultOnly = false)
    {
        $resource = self::getConfigResource();
        $connection = $resource->getConnection();
        $select = $connection->select()->from($resource->getMainTable(), ['value'])->where('path = ?', $path);
        if ($defaultOnly) {
            $select->where('scope = ?', \Magento\Framework\App\Config\ScopeConfigInterface::SCOPE_TYPE_DEFAULT)->where(
                    'scope_id = ?', 0);
        }
        return array_values(array_filter($connection->fetchCol($select), [self::class,'hasValue']));
    }

    // end getStoredValues()

    /**
     * @return \Magento\Config\Model\ResourceModel\Config
     */
    private static function getConfigResource()
    {
        return \Magento\Framework\App\ObjectManager::getInstance()->get('\Magento\Config\Model\ResourceModel\Config');
    }

    // end getConfigResource()

    /**
     * Set Config.
     *
     * @param string $constantKey Constant Key
     * @param string $value Value
     *
     * @return void
     */
    public static function setConfig($constantKey, $value)
    {
        $om = \Magento\Framework\App\ObjectManager::getInstance();
        $om->get('\Magento\Config\Model\ResourceModel\Config')->saveConfig($constantKey, $value,
                \Magento\Framework\App\Config\ScopeConfigInterface::SCOPE_TYPE_DEFAULT, 0);
        $om->get('\Magento\Framework\App\ReinitableConfig')->reinit();
        $om->get('\Magento\Store\Model\StoreManagerInterface')->reinitStores();
    }

    // end setConfig()

    /**
     * Get Config.
     *
     * @param string $constantKey Constant Key
     *
     * @return mixed
     */
    public static function getConfig($constantKey, $order = null)
    {
        $store_id = null;
        if ($order != null) {
            $store_id = $order ['store_id'];
        } else {
            // export und update werden in den getId Methoden nochmals extra ber�cksichtigt.
            if ($constantKey == self::activate_export)
                return true;
            if ($constantKey == self::activate_update)
                return true;
        }

        $value = \Magento\Framework\App\ObjectManager::getInstance()->get(
                '\Magento\Framework\App\Config\ScopeConfigInterface')->getValue($constantKey,
                \Magento\Store\Model\ScopeInterface::SCOPE_STORE, $store_id);
        if ($value === null)
            $value = ''; // to prevent Exception: Deprecated Functionality: str_replace(): Passing null to parameter #3 ($subject)
        return $value;
    }

    // end getConfig()

    /**
     * Get Request Parameter.
     *
     * @param string $key Key
     *
     * @return string
     */
    public static function getRequestParameter($key)
    {
        $value = \Magento\Framework\App\ObjectManager::getInstance()->get('\Magento\Framework\App\Request\Http')->getParam(
                $key);
        // only string parameters; arrays would cause a TypeError in urldecode()
        return is_string($value) ? urldecode($value) : '';
    }

    // end getRequestParameter()

    /**
     * Get Magento Version.
     *
     * @return string
     */
    public static function getVersion()
    {
        $objectManager = \Magento\Framework\App\ObjectManager::getInstance();
        $productMetadata = $objectManager->get('Magento\Framework\App\ProductMetadataInterface');
        return $productMetadata->getVersion();
    }

    // end getVersion()

    /**
     * Output
     *
     * @param mixed $s Data to output
     */
    public static function output($s)
    {
        // do nothing, just return $s. output has to be done in Controller/Main/index.php
        return $s;
    }

    // end output()
    public static function log($s)
    {
        // not using logging for now as logging cant be switched off per module
    }
}//end class