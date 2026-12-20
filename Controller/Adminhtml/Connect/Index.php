<?php

namespace Ltc\Komfortkasse\Controller\Adminhtml\Connect;

use Ltc\Komfortkasse\Helper\Komfortkasse;
use Ltc\Komfortkasse\Helper\KomfortkasseConfig;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\UrlInterface;

/**
 * Creates a one-time pairing token and sends it to Komfortkasse with a form that submits itself.
 * The token proves that the connection was started in the shop admin.
 */
class Index extends \Magento\Backend\App\Action implements HttpGetActionInterface
{
    const ADMIN_RESOURCE = 'Magento_Sales::config_sales';

    /**
     *
     * @var \Magento\Store\Model\StoreManagerInterface
     */
    private $storeManager;

    /**
     *
     * @var \Magento\Framework\Controller\Result\RawFactory
     */
    private $rawFactory;

    /**
     *
     * @var \Magento\Framework\View\LayoutInterface
     */
    private $layout;

    public function __construct(\Magento\Backend\App\Action\Context $context,
            \Magento\Store\Model\StoreManagerInterface $storeManager,
            \Magento\Framework\Controller\Result\RawFactory $rawFactory, \Magento\Framework\View\LayoutInterface $layout)
    {
        parent::__construct($context);
        $this->storeManager = $storeManager;
        $this->rawFactory = $rawFactory;
        $this->layout = $layout;
    }

    /**
     *
     * {@inheritdoc}
     * @see \Magento\Framework\App\ActionInterface::execute()
     */
    public function execute()
    {
        $store = $this->storeManager->getDefaultStoreView();
        // without store code: Komfortkasse reads the orders of all store views through the default store view
        $shopUrl = $store->getBaseUrl(UrlInterface::URL_TYPE_DIRECT_LINK, true);

        $fields = [];
        if (stripos($shopUrl, 'https://') === 0) {
            $fields = ['pairingtoken' => KomfortkasseConfig::createPairingToken(),'shopurl' => $shopUrl,
                    'shopsystem' => 'magento2','pluginversion' => Komfortkasse::PLUGIN_VER,
                    'shopname' => (string) $store->getFrontendName()
            ];
        }

        $block = $this->layout->createBlock(\Magento\Backend\Block\Template::class);
        $block->setTemplate('Ltc_Komfortkasse::connect/form.phtml')->setData('action_url', KomfortkasseConfig::CONNECT_URL)->setData(
                'fields', $fields)->setData('shop_url', $shopUrl);

        $result = $this->rawFactory->create();
        $result->setHeader('Content-Type', 'text/html; charset=utf-8', true);
        // do not send the address of the shop admin to Komfortkasse, do not keep the token
        $result->setHeader('Referrer-Policy', 'no-referrer', true);
        $result->setHeader('Cache-Control', 'no-store', true);
        return $result->setContents($block->toHtml());
    }
}
