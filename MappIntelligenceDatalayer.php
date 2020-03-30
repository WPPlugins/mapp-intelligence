<?php

if (!class_exists('MappIntelligenceDatalayer')) {
    class MappIntelligenceDatalayer
    {
        private $datalayer = array(); // will be exposed to client as window._ti
        private $current_product = array(); // temporary savepoint for product data during product archive loop

        /**
         * Makes sure that ' and " are escaped, also converts numbers to strings.
         * @param array|object $datalayer
         */
        private function decode_datalayer(&$datalayer)
        {
            foreach ($datalayer as &$item) {
                switch (gettype($item)) {
                    case 'string':
                        $item = addslashes(html_entity_decode($item));
                        break;
                    case 'integer':
                    case 'double':
                        $item = strval($item);
                        break;
                    case 'array':
                    case 'object':
                        $this->decode_datalayer($item);
                        break;
                }
            }
            unset($item);
        }

        /**
         * Writes product data either in dataLayer or in _currentProduct
         * @param string $datalayer_key Key in dataLayer
         * @param string|array $data Value for dataLayer
         * @param boolean $write_to_array stores data in 'currentProduct', in case of loop through product archive
         */
        private function product_to_datalayer($datalayer_key, $data, $write_to_array)
        {
            if ($write_to_array) {
                $this->current_product[$datalayer_key] = $data;
            } else {
                $this->datalayer[$datalayer_key] = $data;
            }
        }

        /**
         * Writes page information to dataLayer
         */
        protected function get_page_info()
        {
            $post_id = get_the_ID();
            $post_type = get_post_type();
            $this->datalayer['customFields'] = get_post_custom($post_id);
            $this->datalayer['language'] = get_locale();

            // Pages with single content (post, product, page etc.)
            if (is_singular()) {
                $this->datalayer['pageTitle'] = get_the_title($post_id);
                $this->datalayer['contentCategory']= $post_type;
                $this->datalayer['contentSubcategory']= 'single-' . $post_type;

                // post terms / taxonomies
                $this->datalayer["taxonomies"] = array();
                $taxes = get_object_taxonomies($post_type);
                foreach ($taxes as $t_name) {
                    $post_taxonomy_values = get_the_terms($post_id, $t_name);
                    if (is_array($post_taxonomy_values)) {
                        $this->datalayer["taxonomies"][$t_name] = array();
                        foreach ($post_taxonomy_values as $one_taxonomy_value) {
                            $this->datalayer["taxonomies"][$t_name][] = $one_taxonomy_value->name;

                        }
                    }
                }
                // Archive pages
            } elseif (is_archive() || is_post_type_archive()) {
                $this->datalayer['pageTitle'] = preg_replace(
                    '/\W\|\W$/',
                    '',
                    strip_tags(wp_title('|', false, 'right'))
                );
                $pageNumber = get_query_var('paged');
                $this->datalayer['pageNumber'] = $pageNumber > 0 ? strval($pageNumber) : '1';
                $orderBy = get_query_var('orderby');
                $this->datalayer['orderBy'] = $orderBy !== "" ? $orderBy : "default";
                // loop through the different types of archives
                $f = array('category', 'tag', 'tax', 'author', 'year', 'month', 'day', 'time', 'date');
                for ($i=0; $i<count($f); $i++) {
                    if (call_user_func('is_' . $f[$i])) { // is_category(), is_tag() etc.
                        $this->datalayer['contentSubcategory'] =  $f[$i] . '-' . $post_type;
                        if ($f[$i] === 'category') {
                            $_post_cats = get_the_category();
                            $this->datalayer['category'] = array();
                            foreach ($_post_cats as $_one_cat) {
                                $this->datalayer['category'][] = $_one_cat->name;
                            }
                        }
                        break;
                    }
                }
            }
            // contentCategory for special pages:
            if (is_front_page()) {
                $this->datalayer['contentCategory'] = 'home';
            } elseif (is_search())
                $this->datalayer['contentCategory'] = 'internal search';
        }

        /**
         * Writes search query and amount of results in dataLayer
         */
        protected function get_search_info()
        {
            if (is_search()) {
                global $wp_query;
                $this->datalayer['internalSearch'] = get_search_query();
                $this->datalayer['numberSearchResults'] = $wp_query->post_count;
            }
        }

        /**
         * Gets email address of current user and writes MD5 to 'customerId'
         * Also writes array of user roles to datalayer
         */
        protected function get_user_info()
        {
            $user_id = get_current_user_id();
            if ($user_id !== 0) {
                $user_info = get_userdata($user_id);
                $user_email = $user_info->user_email;
                $this->datalayer['customerId'] = esc_js(md5($user_email));
                $this->datalayer['userRoles'] = $user_info->roles;
            }
        }

        /**
         * Writes order info to datalayer
         */
        protected function get_order_info()
        {
            global $wp;
            if (defined('WC_VERSION') && is_order_received_page()) {
                $order_id = absint($wp->query_vars['order-received']);
                $order = wc_get_order($order_id);

                // products
                $this->datalayer['shoppingCartStatus'] = 'conf';
                $products = $order->get_items();
                $_datalayer_product_index = 0;
                foreach ($products as $product) {
                    $product_id = $product->get_variation_id() === 0 ?
                        $product->get_product_id() : $product->get_variation_id();
                    $this->get_product_info(true, $product_id);
                    $this->datalayer['products'][$_datalayer_product_index]['productQuantity'] =
                        $product->get_quantity();
                    $this->datalayer['products'][$_datalayer_product_index]['productCost'] = $product->get_subtotal();
                    $_datalayer_product_index++;
                }

                // order
                $this->datalayer['orderId'] = $order_id;
                $this->datalayer['totalOrderValue'] = $order->get_total();
                $this->datalayer['subtotalOrderValue'] = $order->get_subtotal();
                $this->datalayer['taxValue'] = $order->get_tax_totals();
                $this->datalayer['couponValue'] = $order->get_discount_total();
                $this->datalayer['shippingMethod'] = $order->get_shipping_method();
                $this->datalayer['shippingCost'] = $order->get_shipping_total();
                $this->datalayer['paymentMethod'] = $order->get_payment_method_title();
                $this->datalayer['currency'] = $order->get_currency();

            }
        }

        /**
         * Rearrange product info on thank-you page to ; format in client
         */
        protected function mappify_order_items()
        {
            if (defined('WC_VERSION') && is_order_received_page()) {
                ?>
                <script>
                    if(window._ti && window._ti.products) {
                        (function(products){
                            var keys = ['Name', 'Cost', 'Id', 'SKU', 'Quantity', 'Category', 'Subcategory'];
                            for (var i = 0; i < keys.length; i++) {
                                var productKey = 'product' + keys[i];
                                var productAmount = products.length;
                                for(var j = 0; j < productAmount; j++) {
                                    var product = products[j];
                                    var newValue = product[productKey] || '';
                                    window._ti[productKey] = window._ti[productKey] || '';
                                    window._ti[productKey] =
                                        window._ti[productKey] + newValue + (j === productAmount - 1 ? '' : ';');
                                }
                            }
                        })(window._ti.products);
                    }
                </script>
                <?php
            }
        }

        /**
         * Writes general product information to dataLayer.
         * @param bool $write_to_array default false, should be set to true if used in item archive loop
         * @param integer $product_id (optional) if not given, id of post is used
         */
        protected function get_product_info($write_to_array = false, $product_id = 0)
        {
            if (defined('WC_VERSION') && is_shop() ||
                is_product_category() || is_product_tag() ||
                is_product() || is_order_received_page()) {
                // handling beginning of loop loop in case of product archive
                if ($write_to_array) {
                    $this->current_product = array();
                }

                if ($product_id === 0) {
                    $product = wc_get_product(get_the_ID());
                } else {
                    $product = wc_get_product($product_id);
                }


                if ($product!== false) {
                    $product_id = $product->get_id();
                    $this->product_to_datalayer('productName', $product->get_title(), $write_to_array);
                    $this->product_to_datalayer('productCost', $product->get_price(), $write_to_array);
                    $this->product_to_datalayer('productId', strval($product_id), $write_to_array);
                    $this->product_to_datalayer('productSKU', $product->get_sku(), $write_to_array);
                    $this->datalayer['currency'] = get_woocommerce_currency();
                    $this->product_to_datalayer('productQuantity', '1', $write_to_array);

                    // stock
                    $stock = $product->get_stock_status();
                    if ($stock === 'outofstock') {
                        $this->product_to_datalayer('productSoldOut', '1', $write_to_array);
                    }

                    // product categories
                    $product_categories = $this->get_product_categories($product_id);
                    $this->product_to_datalayer('productCategory', $product_categories[0], $write_to_array);
                    if (count($product_categories) > 1) {
                        $this->product_to_datalayer('productSubcategory', $product_categories[1], $write_to_array);
                    }
                    $this->product_to_datalayer('productCategories', $product_categories, $write_to_array);
                }

                // handling end of loop loop in case of product archive
                if ($write_to_array) {
                    $this->datalayer['products'] = isset($this->datalayer['products']) ?
                        $this->datalayer['products'] : array();
                    array_push($this->datalayer['products'], $this->current_product);
                    $this->current_product = array();
                }
            }
        }

        // Product helper methods

        /**
         * Gets product category parents based on a product id
         * @param int $product_id
         * @return array
         */
        private function get_product_categories($product_id)
        {
            $product_categories = array();
            $all = get_the_terms($product_id, 'product_cat');
            if ((is_array($all)) && (count($all) > 0)) {
                $product_categories = $this->get_category_parents($all[0]->term_id, 'product_cat');
            }
            return $product_categories;
        }

        /**
         * Gets category parents based on a category id and taxonomie name
         * @param int $category_id
         * @param string $taxonomie
         * @return array|bool|false|string[] Array with product category and parents
         */
        private function get_category_parents($category_id, $taxonomie)
        {
            $parents = get_term_parents_list(
                $category_id,
                $taxonomie,
                array(
                    'format'    => 'name',
                    'separator' => '|||',
                    'link'      => false,
                    'inclusive' => true,
                )
            );
            if (is_string($parents)) {
                return  preg_split('/\|\|\|/', trim($parents, '|||'));
            }
            return false;
        }

        /**
         * Sets product status in dataLayer
         * @param string $status  view | add | conf
         */
        protected function get_product_status($status)
        {
                $this->datalayer['shoppingCartStatus'] = $status;
        }

        /**
         * Filters datalayer before it is exposed to client
         * @param array $filter_keys array of strings with keys to filter
         * @param array $filter_object array where the keys shall be filtered
         * @return void
         */
        private function filter_datalayer($filter_keys, &$filter_object)
        {
            foreach ($filter_keys as $filter_key) {
                if (isset($filter_object[$filter_key])) {
                    unset($filter_object[$filter_key]);
                }
            }
            foreach ($filter_object as &$item) {
                if (gettype($item) === 'array') {
                    $this->filter_datalayer($filter_keys, $item);
                }
            }
        }

        /**
         * Exposes dataLayer to client
         * @param array $config configuration settings of user
         */
        protected function create_ti_datalayer($config)
        {
            $filter_keys = isset($config['General']['filterKeys']) ?
                explode(',', $config['General']['filterKeys']) : array();
            if (count($filter_keys) > 0) {
                $filter_keys = array_map('trim', $filter_keys);
                $this->filter_datalayer($filter_keys, $this->datalayer);
            }
            $this->decode_datalayer($this->datalayer);
            echo '<script>';
            echo 'window._ti = ' . json_encode($this->datalayer) . ';';
			echo 'window._ti.pageName = location.host + location.pathname;';
            echo '</script>';
        }

        /**
         * Adds JS-eventListener on product pages to track 'adding products to cart'
         */
        protected function track_add_product_single()
        {
            if (defined('WC_VERSION') && is_product()) {
                ?>
                <script>
                    jQuery( document ).on( 'click', '.single_add_to_cart_button', function() {
                        window._ti.shoppingCartStatus = 'add';
                        var quantity = document.querySelector('input[name="quantity"]');
                        var backup = JSON.stringify(window._ti);
                        if (quantity) {
                            window._ti.productQuantity = quantity.value;
                            window._ti.productCost = quantity.value * window._ti.productCost;
                        }
                        if (window.wts) {
                            window.wts.push(['send', 'pageupdate']);
                        }
                        window._ti = JSON.parse(backup);
                    });
                </script>
                <?php
            }
        }

        /**
         * Adds JS-eventListener on product archive pages to track 'adding products to cart'
         */
        protected function track_add_product_archive()
        {
            if (defined('WC_VERSION') && (is_shop() || is_product_category() || is_product_tag() || is_product())) {
                ?>
                <script>
                    jQuery( document ).on( 'added_to_cart', function(_, __, ___, el) {
                        var a = jQuery(el[0]).data();
                        var findProduct = false;
                        findProduct = function(id, products) {
                            for (var i = 0; i < products.length; i++) {
                                if(products[i].productId == id) { // will compare int with string!
                                    return i;
                                }
                            }
                        };
                        var productIndex = findProduct(a.product_id, _ti.products);
                        if(productIndex) {
                            //backup
                            var oldProduct = JSON.stringify(window._ti);

                            // add product
                            for (var key in window._ti.products[productIndex]) {
                                if(window._ti.products[productIndex].hasOwnProperty(key)) {
                                    window._ti[key] = window._ti.products[productIndex][key];
                                }
                            }
                            window._ti.productValue = window._ti.products[productIndex]['productValue'] * a.quantity;

                            if (window.wts) {
                                window._ti.shoppingCartStatus = 'view';
                                window._ti.pageRequestType = "virtual";
                                window.wts.push(['send', 'pageupdate']);
                                setTimeout(function(){
                                    window._ti.shoppingCartStatus = 'add';
                                    window.wts.push(['send', 'pageupdate']);
                                    // restore
                                    window._ti = JSON.parse(oldProduct);
                                }, 0);
                            }
                        }
                    });
                </script>
                <?php
            }
        }


        /**
         * Adds JS eventListener when a product variation is selected, sends product view of variation
         */
        protected function product_variant_events()
        {
            if (defined('WC_VERSION') && is_product()) {
                ?>
                <script>
                    jQuery( document ).on( 'found_variation', function( event, product_variation ) {
                        window.wts = window.wts || [];
                        if(window._ti) {
                            window._ti.productAttributes = product_variation.attributes;
                            window._ti.productCost = product_variation.display_price + "";
                            window._ti.productId = product_variation.variation_id + "";
                            window._ti.productSKU = product_variation.sku;
                            if(!product_variation.is_in_stock) {
                                window._ti.productSoldOut = '1';
                            }
                            window.wts.push(['send', 'pageupdate']);
                        }
                    })
                </script>
                <?php
            }
        }

        protected function log($data)
        {
            echo '<script>',"\n";
            echo 'console.log(' . json_encode($data) . ');',"\n";
            echo '</script>',"\n";
        }
    }
}
