<?php

namespace Ltc\Komfortkasse\Model\Config\Backend;

/**
 * Connection field (encryption, access code, API key, keys). Komfortkasse sets it when connecting (init writes it
 * directly to the database). The settings form never saves it: a form opened before connecting would otherwise
 * write the old values back and end the new connection. The command line (bin/magento config:set) still can.
 */
class ConnectionField extends \Magento\Framework\App\Config\Value
{

    /**
     *
     * {@inheritdoc}
     * @see \Magento\Framework\Model\AbstractModel::beforeSave()
     */
    public function beforeSave()
    {
        parent::beforeSave();
        if (PHP_SAPI !== 'cli') {
            $this->_dataSaveAllowed = false;
        }
        return $this;
    }
}
