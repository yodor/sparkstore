<?php
include_once("store/components/ProductListFilter.php");
include_once("store/utils/CatalogParts.php");
include_once("forms/InputForm.php");
include_once("input/DataInputFactory.php");
include_once("input/renderers/SelectField.php");
include_once("iterators/ArrayDataIterator.php");
include_once("iterators/SelectQuery.php");
include_once("sql/SQLSelect.php");
include_once("objects/sql/ClosureFilter.php");
include_once("components/InputComponent.php");
include_once("beans/ConfigBean.php");
include_once("store/utils/ProductPageSettings.php");

/**
 * The default filters of the product lists (the 'Filters' panel): the brand, the attributes of the classes, the
 * variant options - each of the catalog parts the site has on. One select a filter, its choices from the products
 * of the list (the category, the section) without the filters themselves, so a chosen value can be changed; a
 * filter with no choice in the list is not shown. On by default - Content > Config > Product Page switches them off;
 * a site with its own (bookshop) returns them from ProductListContent::createProductFilters().
 *
 * The parameters: 'brand', 'a<attrID>' (an attribute), 'o_<option name>' (an option, spaces as '_') - the value as
 * shown; several values of the checkboxes and the chips joined by '|' (any of them).
 *
 * How each filter is shown - Store > Filters (FiltersBoard, the setting STYLES of store_config, JSON name => style):
 * a select (one value - the default), radio buttons (one value), checkboxes (several), chips (several - buttons
 * that toggle), or not at all.
 */
class CatalogFilters extends ProductListFilter
{
    const string KEY_BRAND = "brand";
    const string PREFIX_ATTRIBUTE = "a";
    const string PREFIX_OPTION = "o_";

    /**
     * input name => array(kind, the key: attrID / option name)
     * @var array<string, array{0:string, 1:string}>
     */
    protected array $kinds = array();

    const string STYLE_SELECT = "select";
    const string STYLE_RADIO = "radio";
    const string STYLE_CHECKBOX = "checkbox";
    const string STYLE_CHIPS = "chips";
    const string STYLE_OFF = "off";

    //the setting of the styles (section store_config)
    const string STYLES = "product_list_filter_styles";

    //the values of one parameter (checkboxes, chips)
    const string SEPARATOR = "|";

    /**
     * The style of each filter: input name => style (the ones not select)
     * @var array<string, string>
     */
    protected array $styles = array();

    /**
     * The choices of each filter after setChoicesSelect: input name => value => the number of products
     * @var array<string, array<string, int>>
     */
    protected array $choices = array();

    /**
     * The binding keys of the filters (one select, several filters)
     */
    protected static int $bindIndex = 0;

    /**
     * The filters without choices in this list - not rendered
     * @var array<string, bool>
     */
    protected array $hidden = array();

    public function __construct()
    {
        parent::__construct(new InputForm());
        //a choice applies itself (applyFilter of product_list.js) - the submit would leave the category
        $this->getSubmitButton()->setRenderEnabled(false);

        $this->styles = CatalogFilters::Styles();
        foreach (CatalogFilters::Available() as $name => $filter) {
            if (($this->styles[$name] ?? "") === CatalogFilters::STYLE_OFF) continue;
            $this->addSelect($name, $filter["label"], $filter["kind"], $filter["key"]);
        }
    }

    /**
     * The filters of the catalog parts the site has on, in their order: input name => array("label", "kind" =>
     * brand / attribute / option, "key" => the attrID / the option name) - the brand, the attributes the products on
     * sale have a value of, the options they are sold in (by the name: Цвят of a class and of a product are one)
     * @return array<string, array{label: string, kind: string, key: string}>
     */
    public static function Available() : array
    {
        $result = array();
        if (CatalogParts::Enabled(CatalogParts::BRANDS)) {
            $result[CatalogFilters::KEY_BRAND] = array("label" => tr("Brand"), "kind" => "brand", "key" => "");
        }

        if (CatalogParts::Enabled(CatalogParts::CLASSES)) {
            $select = new SQLSelect();
            $select->from("attributes a")->join("product_class_attributes pca")->on("pca.attrID = a.attrID")
                ->join("product_class_attribute_values pcav")->on("pcav.pcaID = pca.pcaID")
                ->join("sellable_products sp")->on("sp.prodID = pcav.prodID");
            $select->columns("a.attrID", "a.name");
            $select->group_by = " a.attrID ";
            $select->order("a.attrID", OrderDirection::ASC);
            $query = new SelectQuery($select, "attrID");
            $query->exec();
            while ($row = $query->nextResult()) {
                $attrID = (string)(int)$row->get("attrID");
                $result[CatalogFilters::PREFIX_ATTRIBUTE . $attrID] = array("label" => (string)$row->get("name"), "kind" => "attribute", "key" => $attrID);
            }
            $query->free();
        }

        if (CatalogParts::Enabled(CatalogParts::VARIANTS)) {
            $select = new SQLSelect();
            $select->from("product_variants pv")->join("variant_options vo")->on("vo.voID = pv.voID")
                ->join("variant_options o")->on("o.voID = vo.parentID")
                ->join("sellable_products sp")->on("sp.prodID = pv.prodID");
            $select->columns("o.option_name");
            $select->alias("MIN(o.voID)", "first");
            $select->group_by = " o.option_name ";
            $select->order("first", OrderDirection::ASC);
            $query = new SelectQuery($select, "first");
            $query->exec();
            while ($row = $query->nextResult()) {
                $name = (string)$row->get("option_name");
                $result[CatalogFilters::PREFIX_OPTION . str_replace(" ", "_", $name)] = array("label" => $name, "kind" => "option", "key" => $name);
            }
            $query->free();
        }
        return $result;
    }

    /**
     * The styles - style => its caption
     * @return array<string, string>
     */
    public static function StyleNames() : array
    {
        return array(
            CatalogFilters::STYLE_SELECT => tr("Select"),
            CatalogFilters::STYLE_RADIO => tr("Radio buttons"),
            CatalogFilters::STYLE_CHECKBOX => tr("Checkboxes"),
            CatalogFilters::STYLE_CHIPS => tr("Chips"),
            CatalogFilters::STYLE_OFF => tr("Not shown"),
        );
    }

    /**
     * The saved style of each filter (the ones other than the select): input name => style
     * @return array<string, string>
     */
    public static function Styles() : array
    {
        $config = ConfigBean::Factory();
        $config->setSection(ProductPageSettings::SECTION);
        $styles = json_decode((string)$config->get(CatalogFilters::STYLES, ""), true);
        if (!is_array($styles)) return array();
        $names = CatalogFilters::StyleNames();
        $result = array();
        foreach ($styles as $name => $style) {
            if (is_string($style) && isset($names[$style]) && $style !== CatalogFilters::STYLE_SELECT) $result[(string)$name] = $style;
        }
        return $result;
    }

    /**
     * Save the styles: input name => style (the select is not stored - the default). Filters not listed keep theirs
     * (an option no product is sold in now).
     * @param array<string, string> $styles
     */
    public static function SaveStyles(array $styles) : void
    {
        $names = CatalogFilters::StyleNames();
        $stored = CatalogFilters::Styles();
        foreach ($styles as $name => $style) {
            $style = (string)$style;
            if (!isset($names[$style])) continue;
            if ($style === CatalogFilters::STYLE_SELECT) {
                unset($stored[(string)$name]);
            }
            else {
                $stored[(string)$name] = $style;
            }
        }
        $config = ConfigBean::Factory();
        $config->setSection(ProductPageSettings::SECTION);
        $config->set(CatalogFilters::STYLES, json_encode($stored, JSON_UNESCAPED_UNICODE));
    }

    /**
     * The values of a filter's parameter - several for the checkboxes and the chips
     * @return string[]
     */
    protected function values(string $name, string $value) : array
    {
        $value = trim($value);
        if ($value === "") return array();
        if (!$this->multiple($name)) return array($value);
        return array_values(array_unique(array_filter(array_map("trim", explode(CatalogFilters::SEPARATOR, $value)), fn(string $v) => $v !== "")));
    }

    protected function multiple(string $name) : bool
    {
        $style = $this->styles[$name] ?? CatalogFilters::STYLE_SELECT;
        return $style === CatalogFilters::STYLE_CHECKBOX || $style === CatalogFilters::STYLE_CHIPS;
    }

    /**
     * A select of the form and its filter of the list
     */
    protected function addSelect(string $name, string $label, string $kind, string $key) : void
    {
        $field = DataInputFactory::Create(InputType::SELECT, $name, $label, 0);
        $renderer = $field->getRenderer();
        if ($renderer instanceof SelectField) {
            $renderer->setDefaultOption("--- " . tr("All") . " ---", "");
            $renderer->setIterator(new ArrayDataIterator(array()));
            $renderer->getItemRenderer()->setValueKey(ArrayDataIterator::KEY_ID);
            $renderer->getItemRenderer()->setLabelKey(ArrayDataIterator::KEY_VALUE);
            $renderer->input()?->setAttribute("onChange", "javascript:applyFilter(this)");
        }
        $this->form->addInput($field);
        $this->kinds[$name] = array($kind, $key);
        $this->addFilter($name, new ClosureFilter($label, function (SQLSelect $select, DataInput $input) use ($name, $kind, $key) {
            $values = $this->values($name, (string)$input->getValue());
            if (count($values) > 0) $this->applyFilter($select, $kind, $key, $values);
        }));
    }

    /**
     * The products of the list with one of the values '$values' of the brand / attribute / option
     * @param string[] $values
     */
    protected function applyFilter(SQLSelect $select, string $kind, string $key, array $values) : void
    {
        $bind = ":catalog_filter_" . (CatalogFilters::$bindIndex++);
        $binds = array();
        foreach (array_values($values) as $index => $value) {
            $binds[] = $bind . "_" . $index;
        }
        $in = implode(", ", $binds);
        switch ($kind) {
            case "brand":
                $select->where()->expression("sellable_products.brand_name IN ($in)");
                break;
            case "attribute":
                $select->where()->expression("sellable_products.prodID IN (SELECT pcav.prodID FROM product_class_attribute_values pcav"
                    . " JOIN product_class_attributes pca ON pca.pcaID = pcav.pcaID WHERE pca.attrID = " . (int)$key
                    . " AND pcav.value IN ($in))");
                break;
            case "option":
                $select->where()->expression("sellable_products.prodID IN (SELECT pv.prodID FROM product_variants pv"
                    . " JOIN variant_options vo ON vo.voID = pv.voID JOIN variant_options o ON o.voID = vo.parentID"
                    . " WHERE o.option_name = {$bind}_name AND vo.option_value IN ($in))");
                $select->bind("{$bind}_name", $key);
                break;
            default:
                return;
        }
        foreach (array_values($values) as $index => $value) $select->bind($binds[$index], $value);
    }

    /**
     * The choices of each filter: the values the products of '$list' have (the list without these filters - the
     * category and the section in) - a filter without one is hidden, a chosen value is always a choice
     */
    public function setChoicesSelect(SQLSelect $list) : void
    {
        $products = clone $list;
        $products->columns()->reset();
        $products->columns("sellable_products.prodID");
        $products->orderClear();
        $products->group_by = " sellable_products.prodID ";

        $choices = array();
        foreach ($this->kinds as $name => [$kind, $key]) $choices[$name] = array();

        //value => the number of products with it
        $add = function (string $name, string $value, int $count) use (&$choices) : void {
            if ($value === "" || !isset($choices[$name])) return;
            $choices[$name][$value] = ($choices[$name][$value] ?? 0) + $count;
        };

        if (isset($this->kinds[CatalogFilters::KEY_BRAND])) {
            $select = $products->getAsDerived("l");
            $select->from()->join("products p")->on("p.prodID = l.prodID");
            $select->columns("p.brand_name");
            $select->alias("COUNT(*)", "products");
            $select->where()->expression("p.brand_name IS NOT NULL");
            $select->group_by = " p.brand_name ";
            $select->order("p.brand_name", OrderDirection::ASC);
            $query = new SelectQuery($select, "brand_name");
            $query->exec();
            while ($row = $query->nextResult()) $add(CatalogFilters::KEY_BRAND, (string)$row->get("brand_name"), (int)$row->get("products"));
            $query->free();
        }

        if ($this->haveKind("attribute")) {
            $select = $products->getAsDerived("l");
            $select->from()->join("product_class_attribute_values pcav")->on("pcav.prodID = l.prodID")
                ->join("product_class_attributes pca")->on("pca.pcaID = pcav.pcaID");
            $select->columns("pca.attrID", "pcav.value");
            $select->alias("COUNT(*)", "products");
            $select->group_by = " pca.attrID, pcav.value ";
            $select->order("pca.attrID", OrderDirection::ASC);
            $select->order("pcav.value", OrderDirection::ASC);
            $query = new SelectQuery($select, "attrID");
            $query->exec();
            while ($row = $query->nextResult()) {
                $add(CatalogFilters::PREFIX_ATTRIBUTE . (int)$row->get("attrID"), trim((string)$row->get("value")), (int)$row->get("products"));
            }
            $query->free();
        }

        if ($this->haveKind("option")) {
            //the values in their order (position), the order of the first option with that name
            $select = $products->getAsDerived("l");
            $select->from()->join("product_variants pv")->on("pv.prodID = l.prodID")
                ->join("variant_options vo")->on("vo.voID = pv.voID")
                ->join("variant_options o")->on("o.voID = vo.parentID");
            $select->columns("o.option_name", "vo.option_value");
            $select->alias("MIN(vo.position)", "pos");
            $select->alias("COUNT(DISTINCT l.prodID)", "products");
            $select->group_by = " o.option_name, vo.option_value ";
            $select->order("o.option_name", OrderDirection::ASC);
            $select->order("pos", OrderDirection::ASC);
            $select->order("vo.option_value", OrderDirection::ASC);
            $query = new SelectQuery($select, "option_value");
            $query->exec();
            while ($row = $query->nextResult()) {
                $add(CatalogFilters::PREFIX_OPTION . str_replace(" ", "_", (string)$row->get("option_name")), (string)$row->get("option_value"), (int)$row->get("products"));
            }
            $query->free();
        }

        $shown = 0;
        foreach ($choices as $name => $counts) {
            $input = $this->form->getInput($name);
            $chosen = $this->values($name, (string)$input->getValue());
            //a filter that narrows the list: two choices at least, one of them shared by two products (not the
            //pages of each book) - a chosen one always shows
            $visible = (count($chosen) > 0) || (count($counts) > 1 && max($counts) > 1);
            //the attributes in natural order (32 before 268), the options in their own order
            if ($this->kinds[$name][0] === "attribute") uksort($counts, "strnatcasecmp");
            foreach ($chosen as $value) {
                if (!isset($counts[$value])) $counts[$value] = 0;
            }
            $this->choices[$name] = $counts;
            $values = array();
            foreach (array_keys($counts) as $choice) $values[(string)$choice] = (string)$choice;
            $renderer = $input->getRenderer();
            if ($renderer instanceof SelectField) $renderer->setIterator(new ArrayDataIterator($values));
            if (!$visible) $this->hidden[$name] = true;
            if ($visible) $shown++;
        }
        $this->setRenderEnabled($shown > 0);
    }

    protected function createInputComponent(DataInput $input) : Component
    {
        $name = $input->getName();
        $style = $this->styles[$name] ?? CatalogFilters::STYLE_SELECT;
        if ($style === CatalogFilters::STYLE_SELECT) {
            $cmp = parent::createInputComponent($input);
        }
        else {
            $cmp = new CatalogFilterChoices($input, $style, $this->choices[$name] ?? array(), $this->values($name, (string)$input->getValue()));
        }
        if (isset($this->hidden[$name])) $cmp->setRenderEnabled(false);
        return $cmp;
    }

    /**
     * The chosen filters - the values of the checkboxes and the chips listed with commas
     */
    public function getActiveFilters() : array
    {
        $result = array();
        foreach ($this->form->inputs() as $name => $input) {
            if (!($input instanceof DataInput)) continue;
            $values = $this->values((string)$name, (string)$input->getValue());
            if (count($values) < 1) continue;
            $label = $this->extended_search->isSet((string)$name) ? $this->getFilter((string)$name)->getTitle() : $input->getLabel();
            $result[] = new ActiveFilterItem(array((string)$name), $label, implode(", ", $values));
        }
        return $result;
    }

    protected function haveKind(string $kind) : bool
    {
        foreach ($this->kinds as [$k, $key]) {
            if ($k === $kind) return true;
        }
        return false;
    }
}

/**
 * A filter of CatalogFilters as radio buttons, checkboxes or chips: the caption of the input, then its choices with
 * the number of products. Not posted with the form - product_list.js puts the chosen values in the address
 * (applyFilter for a radio button, applyFilterValues for the checkboxes and the chips).
 */
class CatalogFilterChoices extends InputComponent
{
    protected string $style;

    /**
     * @var array<string, int> value => the number of products
     */
    protected array $choices;

    /**
     * @var string[]
     */
    protected array $chosen;

    /**
     * @param array<string, int> $choices
     * @param string[] $chosen
     */
    public function __construct(DataInput $input, string $style, array $choices, array $chosen)
    {
        $this->style = $style;
        $this->choices = $choices;
        $this->chosen = $chosen;
        parent::__construct($input);
        $this->addClassName("Choices");
        $this->addClassName($style);
    }

    public function setDataInput(DataInput $input): void
    {
        parent::setDataInput($input);
        $this->closure->setClosure($this->renderChoices(...));
    }

    protected function finalize(): void
    {
        parent::finalize();
        $this->setAttribute("role", "group");
        $this->setAttribute("aria-label", Spark::PlainText(tr($this->dataInput->getLabel())));
    }

    protected function choice(string $type, string $group, string $value, string $caption, int $count, bool $checked, string $script) : string
    {
        $field = Spark::AttributeValue($this->dataInput->getName());
        return "<label class='choice'><input type='$type'" . (($group !== "") ? " name='" . Spark::AttributeValue($group) . "'" : "")
            . " value='" . Spark::AttributeValue($value) . "' data-filter='$field' onchange='$script(this)'" . ($checked ? " checked" : "") . ">"
            . "<span class='value'>" . Spark::AttributeValue($caption) . "</span>"
            . (($count > 0 && $this->style !== CatalogFilters::STYLE_CHIPS) ? "<span class='count'>$count</span>" : "") . "</label>";
    }

    public function renderChoices() : void
    {
        echo "<div class='choices'>";
        if ($this->style === CatalogFilters::STYLE_RADIO) {
            $group = "filter_" . $this->dataInput->getName();
            echo $this->choice("radio", $group, "", tr("All"), 0, count($this->chosen) < 1, "applyFilter");
            foreach ($this->choices as $value => $count) {
                echo $this->choice("radio", $group, (string)$value, (string)$value, $count, in_array((string)$value, $this->chosen, true), "applyFilter");
            }
        }
        else {
            foreach ($this->choices as $value => $count) {
                echo $this->choice("checkbox", "", (string)$value, (string)$value, $count, in_array((string)$value, $this->chosen, true), "applyFilterValues");
            }
        }
        echo "</div>";
    }
}
