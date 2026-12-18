<?php
include_once("beans/ConfigBean.php");
include_once("store/utils/CatalogParts.php");

/**
 * The product page settings of the catalog - checkboxes of Content > Config (section store_config, the group
 * 'Product Page'): the product query, in-stock notice and phone order buttons (on until saved off) and the stock
 * amount (off), the note under the buttons. The order buttons (Fast Order, Buy) come with the store features
 * (DetailsSidePane).
 */
class ProductPageSettings
{
    const string SECTION = "store_config";

    const string BUTTON_QUERY = "product_button_query";
    const string BUTTON_NOTIFY = "product_button_notify";
    const string BUTTON_PHONE = "product_button_phone";
    const string SHOW_STOCK = "product_show_stock";
    //the brand of the product: under the title of the product page / above the name in the product lists (off)
    const string SHOW_BRAND = "product_show_brand";
    const string SHOW_BRAND_LIST = "product_list_show_brand";
    //the filters of the product lists (CatalogFilters: brand, attributes, options) - on
    const string LIST_FILTERS = "product_list_filters";
    //an order takes its pieces off the stock (of the product, of the combination) - off for a site that never set it;
    //a new site starts with it on (StoreDeployment::databaseDefaults); a site's own OrderProcessor() still decides
    const string ORDERS_TAKE_STOCK = "orders_take_stock";
    //a note under the buttons of every product page (HTML of the editor) - announcements of the store
    const string NOTE = "product_page_note";

    /**
     * The default of each setting (a setting never saved) - SparkStoreConfigForm shows the same
     * @var array<string, bool>
     */
    const array DEFAULTS = array(
        ProductPageSettings::BUTTON_QUERY => true,
        ProductPageSettings::BUTTON_NOTIFY => true,
        ProductPageSettings::BUTTON_PHONE => true,
        ProductPageSettings::SHOW_STOCK => false,
        ProductPageSettings::SHOW_BRAND => false,
        ProductPageSettings::SHOW_BRAND_LIST => false,
        ProductPageSettings::LIST_FILTERS => true,
        ProductPageSettings::ORDERS_TAKE_STOCK => false,
    );

    /**
     * @var array<string, bool> the settings read in this request - a list asks for each of its items
     */
    protected static array $read = array();

    /**
     * The note of the product pages (HTML) - '' without one. A note never saved here: the old 'delivery_info' text of
     * the delivery settings (the bookshop showed it under the buttons)
     */
    public static function Note() : string
    {
        $config = ConfigBean::Factory();
        $config->setSection(ProductPageSettings::SECTION);
        $note = $config->get(ProductPageSettings::NOTE, null);
        if (is_null($note)) {
            $config->setSection("delivery_options");
            $note = $config->get("delivery_info", "");
        }
        return trim((string)$note);
    }

    /**
     * The setting '$key' - its default when never saved
     */
    public static function Get(string $key) : bool
    {
        if (isset(ProductPageSettings::$read[$key])) return ProductPageSettings::$read[$key];
        return ProductPageSettings::$read[$key] = ProductPageSettings::Read($key);
    }

    /**
     * The brand shown by the setting '$key' (SHOW_BRAND, SHOW_BRAND_LIST) - never with the brands switched off
     */
    public static function ShowBrand(string $key) : bool
    {
        return CatalogParts::Enabled(CatalogParts::BRANDS) && ProductPageSettings::Get($key);
    }

    protected static function Read(string $key) : bool
    {
        $default = ProductPageSettings::DEFAULTS[$key] ?? false;
        $config = ConfigBean::Factory();
        $config->setSection(ProductPageSettings::SECTION);
        $value = $config->get($key, null);
        if (is_null($value)) return $default;
        return (bool)(int)$value;
    }
}
