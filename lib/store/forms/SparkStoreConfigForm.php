<?php
include_once("forms/InputForm.php");
include_once("input/DataInputFactory.php");
include_once("store/utils/ProductPageSettings.php");
include_once("store/utils/CatalogParts.php");

/**
 * Content > Config > Base (section store_config) - in tabs (content.config.base.php, FormRenderer::setGroupTabs):
 * the store, orders and stock, the product page, the product lists, the footer, the credit modules. One Save sends
 * them all. The settings are keyed by the input names - the groups only arrange them.
 */
class SparkStoreConfigForm extends InputForm
{

    public function __construct()
    {

        parent::__construct();

        //the store: the header line, the home popup, the chat
        $grp_store = new InputGroup("store", "Store");
        $grp_store->setDescription("The line of the header, the banner of the home page, the chat of the site.");
        $this->addGroup($grp_store);

        $field = DataInputFactory::Create(InputType::TEXTAREA, "marquee_text", "Header Marquee Text", 0);
        $this->addInput($field, $grp_store);

        $field = DataInputFactory::Create(InputType::SESSION_IMAGE, "home_banner_popup", "Banner Image (Home page banner popup)", 0);
        $this->addInput($field, $grp_store);

        $field = DataInputFactory::Create(InputType::TEXT, "tawkto_id", "Tawk.to Chat Plugin ID", 0);
        $this->addInput($field, $grp_store);

        //orders and stock
        $grp_orders = new InputGroup("orders", "Orders and stock");
        $grp_orders->setDescription("Where the orders go and what an order does to the stock. The phone is also the one of the phone order button.");
        $this->addGroup($grp_orders);

        $field = DataInputFactory::Create(InputType::TEXT, "email_orders", "Email (For receiving orders)", 0);
        $this->addInput($field, $grp_orders);

        $field = DataInputFactory::Create(InputType::TEXT, "phone_orders", "Phone (For receiving orders)", 0);
        $this->addInput($field, $grp_orders);

        $field = DataInputFactory::Create(InputType::CHECKBOX, ProductPageSettings::ORDERS_TAKE_STOCK, "Take the ordered pieces off the stock", 0);
        $field->setValue(0);
        $this->addInput($field, $grp_orders);

        //the product page of the catalog - the buttons on until saved off; the order buttons come with the features
        $grp_productPage = new InputGroup("productPage", "Product Page");
        $grp_productPage->setDescription("The buttons, the stock amount, the brand and a note of the product page. Fast Order and Buy come with the store features of the site.");
        $this->addGroup($grp_productPage);

        $field = DataInputFactory::Create(InputType::CHECKBOX, ProductPageSettings::BUTTON_QUERY, "Product query button", 0);
        $field->setValue(1);
        $this->addInput($field, $grp_productPage);

        $field = DataInputFactory::Create(InputType::CHECKBOX, ProductPageSettings::BUTTON_NOTIFY, "Notify when in stock button", 0);
        $field->setValue(1);
        $this->addInput($field, $grp_productPage);

        $field = DataInputFactory::Create(InputType::CHECKBOX, ProductPageSettings::BUTTON_PHONE, "Phone order button (the phone of the orders)", 0);
        $field->setValue(1);
        $this->addInput($field, $grp_productPage);

        $field = DataInputFactory::Create(InputType::CHECKBOX, ProductPageSettings::SHOW_STOCK, "Show the stock amount", 0);
        $field->setValue(0);
        $this->addInput($field, $grp_productPage);

        if (CatalogParts::Enabled(CatalogParts::BRANDS)) {
            $field = DataInputFactory::Create(InputType::CHECKBOX, ProductPageSettings::SHOW_BRAND, "Show the brand on the product page", 0);
            $field->setValue(0);
            $this->addInput($field, $grp_productPage);
        }

        $field = DataInputFactory::Create(InputType::MCE_TEXTAREA, ProductPageSettings::NOTE, "Note under the buttons (every product page)", 0);
        $this->addInput($field, $grp_productPage);

        $field = DataInputFactory::Create(InputType::MCE_TEXTAREA, "products_howtoorder", "How To Order Description", 0);
        $this->addInput($field, $grp_productPage);

        //the product lists
        $grp_lists = new InputGroup("lists", "Product lists");
        $grp_lists->setDescription("The filters and the brand of the lists, the text under the list of all the products. How each filter is shown: Store > Filters.");
        $this->addGroup($grp_lists);

        $field = DataInputFactory::Create(InputType::CHECKBOX, ProductPageSettings::LIST_FILTERS, "Filters on the product lists (brand, attributes, options)", 0);
        $field->setValue(1);
        $this->addInput($field, $grp_lists);

        if (CatalogParts::Enabled(CatalogParts::BRANDS)) {
            $field = DataInputFactory::Create(InputType::CHECKBOX, ProductPageSettings::SHOW_BRAND_LIST, "Show the brand in the product lists", 0);
            $field->setValue(0);
            $this->addInput($field, $grp_lists);
        }

        $field = DataInputFactory::Create(InputType::MCE_TEXTAREA, "product_list_footer", "All products list footer (When no category is selected)", 0);
        $this->addInput($field, $grp_lists);

        //the footer: the round buttons, the info texts
        $grp_footer = new InputGroup("footer", "Footer");
        $grp_footer->setDescription("The round buttons of the site footer (an empty address - no button) and the info texts of the page footer.");
        $this->addGroup($grp_footer);

        $field = DataInputFactory::Create(InputType::TEXT, "facebook_url", "Facebook URL", 0);
        $this->addInput($field, $grp_footer);

        $field = DataInputFactory::Create(InputType::TEXT, "instagram_url", "Instagram URL", 0);
        $this->addInput($field, $grp_footer);

        $field = DataInputFactory::Create(InputType::TEXT, "youtube_url", "Youtube URL", 0);
        $this->addInput($field, $grp_footer);

        $field = DataInputFactory::Create(InputType::TEXTAREA, "maps_url", "Google Maps URL", 0);
        $this->addInput($field, $grp_footer);

        $field = DataInputFactory::Create(InputType::TEXTAREA, "phone_text", "Phone Text", 0);
        $this->addInput($field, $grp_footer);

        $field = DataInputFactory::Create(InputType::TEXTAREA, "email_text", "Email Text", 0);
        $this->addInput($field, $grp_footer);

        $field = DataInputFactory::Create(InputType::TEXTAREA, "address_text", "Address Text", 0);
        $this->addInput($field, $grp_footer);

        $field = DataInputFactory::Create(InputType::TEXTAREA, "working_hours_text", "Working hours Text", 0);
        $this->addInput($field, $grp_footer);

        //the credit buttons of the product page
        $grp_modules = new InputGroup("modules", "Credit modules");
        $grp_modules->setDescription("The accounts of the credit buttons of the product page - TBI and UniCredit.");
        $this->addGroup($grp_modules);

        $field = DataInputFactory::Create(InputType::TEXT, "tbi_uid", "TBI Store UID", 0);
        $this->addInput($field, $grp_modules);

        $field = DataInputFactory::Create(InputType::TEXT, "tbi_fusion_style", "TBI Fusion Style", 0);
        $this->addInput($field, $grp_modules);

        $field = DataInputFactory::Create(InputType::TEXT, "tbi_fusion_script", "TBI Fusion Script", 0);
        $this->addInput($field, $grp_modules);

        $field = DataInputFactory::Create(InputType::TEXT, "uncr_otp_user", "UniCredit OTP User", 0);
        $this->addInput($field, $grp_modules);

        $field = DataInputFactory::Create(InputType::TEXT, "uncr_otp_pass", "UniCredit OTP Pass", 0);
        $this->addInput($field, $grp_modules);

        $field = DataInputFactory::Create(InputType::TEXT, "uncr_kop", "UniCredit KOP", 0);
        $this->addInput($field, $grp_modules);

        $field = DataInputFactory::Create(InputType::CHECKBOX, "uncr_test", "UniCredit testing environment", 0);
        $this->addInput($field, $grp_modules);

    }

}
