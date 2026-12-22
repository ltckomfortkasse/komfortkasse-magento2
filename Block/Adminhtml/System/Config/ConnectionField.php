<?php

namespace Ltc\Komfortkasse\Block\Adminhtml\System\Config;

use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * Connection field, shown read-only: Komfortkasse sets it when connecting.
 */
class ConnectionField extends \Magento\Config\Block\System\Config\Form\Field
{

    /**
     *
     * {@inheritdoc}
     * @see \Magento\Config\Block\System\Config\Form\Field::_getElementHtml()
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        if ($element->getType() === 'select') {
            $element->setDisabled(true);
        } else {
            $element->setReadonly(true);
        }
        return parent::_getElementHtml($element);
    }
}
