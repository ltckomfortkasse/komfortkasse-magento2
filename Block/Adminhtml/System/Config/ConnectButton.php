<?php

namespace Ltc\Komfortkasse\Block\Adminhtml\System\Config;

use Ltc\Komfortkasse\Helper\KomfortkasseConfig;
use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * Connection status and "Connect with Komfortkasse" button in the settings
 */
class ConnectButton extends \Magento\Config\Block\System\Config\Form\Field
{
    protected $_template = 'Ltc_Komfortkasse::system/config/connect_button.phtml';

    /**
     *
     * {@inheritdoc}
     * @see \Magento\Config\Block\System\Config\Form\Field::render()
     */
    public function render(AbstractElement $element)
    {
        // not a setting: no scope label, no "use default" checkbox
        $element->unsScope()->unsCanUseWebsiteValue()->unsCanUseDefaultValue();
        return parent::render($element);
    }

    /**
     *
     * {@inheritdoc}
     * @see \Magento\Config\Block\System\Config\Form\Field::_getElementHtml()
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        return $this->toHtml();
    }

    /**
     *
     * @return bool
     */
    public function isConnected()
    {
        return KomfortkasseConfig::hasAccessCode();
    }

    /**
     * Page that creates the pairing token and sends it to Komfortkasse
     *
     * @return string
     */
    public function getConnectUrl()
    {
        return $this->getUrl('komfortkasse/connect/index');
    }
}
