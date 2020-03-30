<?php


include_once('MappIntelligenceLifeCycle.php');


class MappIntelligence extends MappIntelligenceLifeCycle
{

    /**
     * @return array of option meta data.
     */
    public function getOptionMetaData()
    {
        return array(
            'mappConfig' => array(__('Mapp configuration', 'mapp'))
        );
    }

    protected function initOptions()
    {
		$this->addOption('mappConfig', '{\"General\":{\"v\":5,\"tiId\":\"111111111111111\",\"tiDomain\":\"responder.wt-safetag.com\",\"filterKeys\":\"customFields\"}}');
    }

    public function getPluginDisplayName()
    {
        return 'Mapp Intelligence';
    }

    protected function getMainPluginFileName()
    {
        return 'mapp_intelligence.php';
    }

    // Get the configuration from database
    private function getConfiguration()
    {
        $mappConfig = $this->getOption('mappConfig', "{}");
        return json_decode(stripslashes($mappConfig), true);
    }
    private $config = array();

    public function __construct()
    {
        $this->config = $this->getConfiguration();
    }

    /**
     * returns false if plugin setting 'track wp users' is not checked and
     * user is logged in and has one of the employeeRoles
     * @return bool
     */
    private function shall_user_be_tracked()
    {
        if (!isset($this->config["General"]["excludeWpUser"]) || $this->config["General"]["excludeWpUser"] === false) {
            return true;
        } else { // case user not logged in
            $id = get_current_user_id();
            if ($id === 0) {
                return true;
            } else { // user logged in as one of those roles
                $employeeRoles = array('administrator', 'editor', 'author', 'contributor', 'shop_manager');
                $userRoles = get_userdata($id)->roles;
                for ($i = 0; $i < count($userRoles); $i++) {
                    if (in_array($userRoles[$i], $employeeRoles)) {
                        return false;
                    }
                }
                return true; // user logged in as other role
            }
        }
    }

    public function addActionsAndFilters()
    {

        // Add options administration page
        add_action('admin_menu', array(&$this, 'addSettingsSubMenuPage'));

        // Add Actions & Filters
        add_action('wp_head', array(&$this, 'wp_head_actions'));
        add_action('woocommerce_after_shop_loop_item', array(&$this, 'woo_item_loop_actions'));
        add_action('woocommerce_before_single_product', array(&$this, 'woo_single_product'));
        add_action('woocommerce_thankyou', array(&$this, 'woo_after_order_actions'));
        add_action('wp_footer', array(&$this, 'wp_footer_actions'));
    }

    public function wp_head_actions()
    {
        $this->get_page_info();
        $this->get_search_info();
        $this->get_user_info();
    }

    public function woo_single_product()
    {
        $this->get_product_info();
        $this->get_product_status('view');
    }

    public function woo_after_order_actions()
    {
        $this->get_order_info();
    }

    public function wp_footer_actions()
    {
        $this->create_ti_datalayer($this->config);
        $this->mappify_order_items();
        if ($this->config['General']['v'] === 5 && $this->shall_user_be_tracked()) {
            $this->ti_loader();
            $this->track_add_product_single();
            $this->track_add_product_archive();
            $this->product_variant_events();
        }
    }

    public function woo_item_loop_actions()
    {
        $this->get_product_info(true);
    }


    private function ti_loader()
    {
        $tiId =  $this->config['General']['tiId'];
        $tiDomain = $this->config['General']['tiDomain'] ? $this->config['General']['tiDomain'] : '' ;
        echo '<script>',"\n";
        echo "window._tiConfig = window._tiConfig || {","\n";
        echo "tiDomain: '" . $tiDomain . "',","\n";
        echo "tiId: '" . $tiId . "',","\n";
        echo "option: {}\n";
        echo "};","\n";
        echo '(function(a,d,c,f){a.wts=a.wts||[];var g=function(b){var a="";b.customDomain&&b.customPath?a=b.customDomain+"/"+b.customPath:b.tiDomain&&b.tiId&&(a=b.tiDomain+"/resp/api/get/"+b.tiId+"?url="+encodeURIComponent("https://"+d.location.host+"/")+"&v=5");if(b.option)for(var c in b.option)a+="&"+c+"="+encodeURIComponent(b.option[c]);return a};if(-1===d.cookie.indexOf("wt_r=1")){var e=d.getElementsByTagName(c)[0];c=d.createElement(c);c.async=!0;c.onload=function(){if("undefined"!==typeof a.wt_r&&!isNaN(a.wt_r)){var b=';
        echo 'new Date,c=b.getTime()+1E3*parseInt(a.wt_r);b.setTime(c);d.cookie="wt_r=1;path=/;expires="+b.toUTCString()}};c.onerror=function(){"undefined"!==typeof a.wt_mcp_hide&&"function"===typeof a.wt_mcp_hide.show&&(a.wt_mcp_hide.show(),a.wt_mcp_hide.show=function(){})};c.src="//"+g(f);e.parentNode.insertBefore(c,e)}})(window,document,"script",_tiConfig);';
        echo '</script>',"\n";
    }
}
