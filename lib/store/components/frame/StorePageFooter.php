<?php
include_once("store/components/frame/StoreSection.php");
include_once("components/Button.php");
include_once("beans/ConfigBean.php");
include_once("beans/DynamicPagesBean.php");
include_once("utils/url/DynamicPageURL.php");
include_once("store/beans/ContactAddressesBean.php");
include_once("components/FooterMenu.php");

/**
 * The page footer of the store frame (after the content of every page): the footer menu (Content > Menus > Footer
 * menu - its columns; without one a column of the links to the pages marked 'footer_page') and a column per address
 * marked for the footer (Content > Addresses): phone, e-mail, address,
 * working hours. A column without content is left out.
 */
class StorePageFooter extends StoreSection
{
    /**
     * The place of the pages listed in the page footer (DynamicPageRoles - registered by sparkstore.php)
     */
    const string PAGE_ROLE = "footer_page";

    public function __construct()
    {
        parent::__construct();
        $this->stylesheet = Spark::Get(StoreConfig::STORE_LOCAL) . "/css/frame/StorePageFooter.css";
        $this->addClassName("pageFooter");
        $this->content()->setTagName("footer");
    }

    public function fill(Container $content, StorePage $page) : void
    {
        $columns = new Container(false);
        $columns->setComponentClass("columns");

        //the footer menu (Content > Menus > Footer menu) - its columns; without one the pages marked for the footer
        $footerMenu = new FooterMenu();
        if (!$footerMenu->isEmpty()) {
            $columns->items()->append($footerMenu);
        }
        else {
            $this->appendPageLinks($columns);
        }

        //a column per address - two shops side by side
        foreach (StorePageFooter::Contacts() as $items) {
            $columnAddress = new Container(false);
            $columnAddress->setComponentClass("column address");
            $space = new Container(false);
            $space->setComponentClass("space");
            $columnAddress->items()->append($space);
            $this->fillContacts($space, $items);
            $columns->items()->append($columnAddress);
        }

        //nothing to show - no empty band
        if ($columns->items()->count() > 0) $content->items()->append($columns);
    }

    /**
     * The links to the pages with the place 'footer_page' (Content > Pages), in their admin order - one column
     */
    protected function appendPageLinks(Container $columns) : void
    {
        $columnLinks = new Container(false);
        $columnLinks->setComponentClass("column page_links");
        $dp = new DynamicPagesBean();
        $query = $dp->roleQuery(array(StorePageFooter::PAGE_ROLE), true, "item_title");
        $query->exec();
        while ($result = $query->nextResult()) {
            $linkButton = Button::Action($result->get("item_title"), DynamicPageURL::Page((int)$result->get("dpID"), (string)$result->get("item_title"))->toString());
            $linkButton->setComponentClass("item");
            $linkButton->setTitle($result->get("item_title"));
            $columnLinks->items()->append($linkButton);
        }
        if ($columnLinks->items()->count() > 0) $columns->items()->append($columnLinks);
    }

    /**
     * The contacts of the page footer: one list per address - key (phone, email, location, working_hours) => HTML.
     * The addresses of Content > Addresses marked 'Show in the page footer', in their order; none marked: the four
     * texts of the store config of before (phone_text, email_text, address_text, working_hours_text - an older site
     * until an address is marked).
     * @return array<int, array<string, string>>
     */
    public static function Contacts() : array
    {
        $result = array();
        $bean = new ContactAddressesBean();
        if ($bean->haveColumn("footer")) {
            $query = $bean->query("caID", "city", "address", "phone", "email", "working_hours", "position");
            $query->stmt->where()->match("footer", 1);
            $query->stmt->order("position", OrderDirection::ASC);
            $query->exec();
            while ($row = $query->next()) {
                $location = trim(implode(", ", array_filter(array(trim((string)$row["city"]), trim((string)$row["address"])), fn($v) => $v !== "")));
                $items = array(
                    "phone" => StorePageFooter::Lines((string)$row["phone"]),
                    "email" => StorePageFooter::Lines((string)$row["email"]),
                    "location" => StorePageFooter::Lines($location),
                    "working_hours" => StorePageFooter::Lines((string)$row["working_hours"]),
                );
                $items = array_filter($items, fn($v) => $v !== "");
                if (count($items) > 0) $result[] = $items;
            }
            $query->free();
        }
        if (count($result) > 0) return $result;

        $cfg = ConfigBean::Factory();
        $cfg->setSection("store_config");
        $items = array();
        foreach (array("phone" => "phone_text", "email" => "email_text", "location" => "address_text", "working_hours" => "working_hours_text") as $key => $setting) {
            $value = trim(str_replace("\\r\\n", "<BR>", (string)$cfg->get($setting)));
            //an empty contact shows nothing (not its icon alone)
            if ($value !== "") $items[$key] = $value;
        }
        return (count($items) > 0) ? array($items) : array();
    }

    /**
     * A text of an address as HTML - escaped, its lines kept
     */
    protected static function Lines(string $text) : string
    {
        $lines = array_filter(array_map("trim", preg_split('/\R/', trim($text))), fn($v) => $v !== "");
        return implode("<BR>", array_map(fn($line) => Spark::AttributeValue($line), $lines));
    }

    protected function fillContacts(Container $space, array $items) : void
    {
        foreach ($items as $key => $val) {
            $item = new Container(false);
            $item->setComponentClass("text");
            $item->addClassName($key);
            $space->items()->append($item);

            $icon = new Component(false);
            $icon->setComponentClass("icon");
            $item->items()->append($icon);

            $value = new Component(false);
            $value->setComponentClass("value");
            $value->setContents($val);
            $item->items()->append($value);
        }
    }
}
