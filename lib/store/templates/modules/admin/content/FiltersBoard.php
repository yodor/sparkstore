<?php
include_once("store/templates/modules/admin/content/StoreBoard.php");
include_once("store/components/CatalogFilters.php");
include_once("store/utils/ProductPageSettings.php");
include_once("beans/ConfigBean.php");

/**
 * Store > Filters: the filters of the product lists (CatalogFilters) - on or off for the whole site (the setting
 * LIST_FILTERS, also on Content > Config), then each filter the catalog has (the brand, the attributes, the options
 * the products on sale are sold in) with the way it is shown: a select, radio buttons, checkboxes, chips or not at
 * all. A site with filters of its own (ProductListContent::createProductFilters) does not use these.
 */
class FiltersBoard extends StoreBoard
{
    protected function getContentTitle(): string
    {
        return "Filters";
    }

    public function setup(TemplateConfig $config): void
    {
        parent::setup($config);
        $config->title = tr("Filters");
        $config->clearNavigation = true;
    }

    protected function action(string $action, array $args): string
    {
        if ($action === "switch") {
            $config = ConfigBean::Factory();
            $config->setSection(ProductPageSettings::SECTION);
            $config->set(ProductPageSettings::LIST_FILTERS, ((string)($args[0] ?? "") === "on") ? 1 : 0);
            return "";
        }
        if ($action === "save") {
            $available = CatalogFilters::Available();
            $styles = array();
            foreach ((array)($_POST["style"] ?? array()) as $name => $style) {
                if (isset($available[(string)$name])) $styles[(string)$name] = (string)$style;
            }
            CatalogFilters::SaveStyles($styles);
            return tr("The filters are saved");
        }
        throw new Exception("Unknown action");
    }

    protected function html(): string
    {
        $on = ProductPageSettings::Get(ProductPageSettings::LIST_FILTERS);
        $html = "<p class='help'>" . self::E(tr("The filters of the product lists - the visitor narrows a category by brand, by an attribute or an option. Each filter shows only the values of the products in the list and is hidden when it narrows nothing.")) . "</p>";

        $html .= "<div class='card'><form method='post' class='head'>"
            . "<strong class='name'>" . self::E(tr("Filters of the product lists")) . "</strong>"
            . "<span class='badge'>" . self::E($on ? tr("On") : tr("Off")) . "</span>"
            . "<span class='actions'>" . self::Button("switch:" . ($on ? "off" : "on"), $on ? tr("Switch off") : tr("Switch on")) . "</span></form></div>";

        $available = CatalogFilters::Available();
        $styles = CatalogFilters::Styles();
        $names = CatalogFilters::StyleNames();
        $kinds = array("brand" => tr("Brand"), "attribute" => tr("Attribute"), "option" => tr("Option"));

        $html .= "<h2 class='section'>" . self::E(tr("How each filter is shown")) . "</h2>";
        $html .= "<p class='help'>" . self::E(tr("A select and radio buttons choose one value; checkboxes and chips several (the products with any of them). Chips suit short values - sizes, colours; checkboxes and radio buttons a few values; a select a long list.")) . "</p>";
        if (count($available) < 1) {
            return $html . "<div class='card'><span class='none'>" . self::E(tr("No filters yet - the brands, attributes and options of the products on sale make them")) . "</span></div>";
        }

        $rows = "";
        foreach ($available as $name => $filter) {
            $style = $styles[$name] ?? CatalogFilters::STYLE_SELECT;
            $choices = "";
            foreach ($names as $value => $caption) {
                $choices .= "<label class='chip'><input type='radio' name='style[" . self::E($name) . "]' value='" . self::E($value) . "'" . (($value === $style) ? " checked" : "") . ">"
                    . "<span>" . self::E($caption) . "</span></label>";
            }
            $rows .= "<tr" . (($style === CatalogFilters::STYLE_OFF) ? " class='none'" : "") . "><th scope='row'>" . self::E($filter["label"])
                . " <span class='badge'>" . self::E($kinds[$filter["kind"]] ?? $filter["kind"]) . "</span></th>"
                . "<td><div class='chips' role='radiogroup' aria-label='" . self::E($filter["label"]) . "'>" . $choices . "</div></td></tr>";
        }
        $html .= "<form method='post' class='card'><table class='filters'><tbody>" . $rows . "</tbody></table>"
            . "<div class='bar'>" . ($on ? "" : "<span class='help'>" . self::E(tr("The filters are switched off - the choices are kept for when they are on")) . "</span>")
            . self::Button("save", tr("Save")) . "</div></form>";
        return $html;
    }
}
