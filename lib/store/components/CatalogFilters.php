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

/**
 * The default filters of the product lists (the 'Filters' panel): the brand, the attributes of the classes, the
 * variant options - each of the catalog parts the site has on. One select a filter, its choices from the products
 * of the list (the category, the section) without the filters themselves, so a chosen value can be changed; a
 * filter with no choice in the list is not shown. On by default - Content > Config > Product Page switches them off;
 * a site with its own (bookshop) returns them from ProductListContent::createProductFilters().
 *
 * The parameters: 'brand', 'a<attrID>' (an attribute), 'o_<option name>' (an option, spaces as '_') - the value as
 * shown.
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

        if (CatalogParts::Enabled(CatalogParts::BRANDS)) {
            $this->addSelect(CatalogFilters::KEY_BRAND, tr("Brand"), "brand", "");
        }

        if (CatalogParts::Enabled(CatalogParts::CLASSES)) {
            //the attributes the products on sale have a value of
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
                $this->addSelect(CatalogFilters::PREFIX_ATTRIBUTE . $attrID, (string)$row->get("name"), "attribute", $attrID);
            }
            $query->free();
        }

        if (CatalogParts::Enabled(CatalogParts::VARIANTS)) {
            //the options the products on sale are sold in - by the name (Цвят of a class and of a product are one)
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
                $this->addSelect(CatalogFilters::PREFIX_OPTION . str_replace(" ", "_", $name), $name, "option", $name);
            }
            $query->free();
        }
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
        $this->addFilter($name, new ClosureFilter($label, function (SQLSelect $select, DataInput $input) use ($kind, $key) {
            $this->applyFilter($select, $kind, $key, (string)$input->getValue());
        }));
    }

    /**
     * The products of the list with the value '$value' of the brand / attribute / option
     */
    protected function applyFilter(SQLSelect $select, string $kind, string $key, string $value) : void
    {
        $bind = ":catalog_filter_" . (CatalogFilters::$bindIndex++);
        switch ($kind) {
            case "brand":
                $select->where()->expression("sellable_products.brand_name = $bind");
                break;
            case "attribute":
                $select->where()->expression("sellable_products.prodID IN (SELECT pcav.prodID FROM product_class_attribute_values pcav"
                    . " JOIN product_class_attributes pca ON pca.pcaID = pcav.pcaID WHERE pca.attrID = " . (int)$key
                    . " AND pcav.value = $bind)");
                break;
            case "option":
                $select->where()->expression("sellable_products.prodID IN (SELECT pv.prodID FROM product_variants pv"
                    . " JOIN variant_options vo ON vo.voID = pv.voID JOIN variant_options o ON o.voID = vo.parentID"
                    . " WHERE o.option_name = {$bind}_name AND vo.option_value = $bind)");
                $select->bind("{$bind}_name", $key);
                break;
            default:
                return;
        }
        $select->bind($bind, $value);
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
            $value = (string)$input->getValue();
            //a filter that narrows the list: two choices at least, one of them shared by two products (not the
            //pages of each book) - a chosen one always shows
            $visible = ($value !== "") || (count($counts) > 1 && max($counts) > 1);
            //the attributes in natural order (32 before 268), the options in their own order
            if ($this->kinds[$name][0] === "attribute") uksort($counts, "strnatcasecmp");
            $values = array();
            foreach (array_keys($counts) as $choice) $values[(string)$choice] = (string)$choice;
            if ($value !== "") $values[$value] = $value;
            $renderer = $input->getRenderer();
            if ($renderer instanceof SelectField) $renderer->setIterator(new ArrayDataIterator($values));
            if (!$visible) $this->hidden[$name] = true;
            if ($visible) $shown++;
        }
        $this->setRenderEnabled($shown > 0);
    }

    protected function createInputComponent(DataInput $input) : Component
    {
        $cmp = parent::createInputComponent($input);
        if (isset($this->hidden[$input->getName()])) $cmp->setRenderEnabled(false);
        return $cmp;
    }

    protected function haveKind(string $kind) : bool
    {
        foreach ($this->kinds as [$k, $key]) {
            if ($k === $kind) return true;
        }
        return false;
    }
}
