<?php
include_once("store/templates/modules/admin/content/StoreBoard.php");
include_once("store/beans/VariantOptionsBean.php");
include_once("input/validators/SingleScriptValidator.php");
include_once("store/beans/ProductClassesBean.php");
include_once("store/beans/ProductsBean.php");
include_once("sql/SQLSelect.php");
include_once("sql/SQLUpdate.php");
include_once("iterators/SelectQuery.php");
include_once("db/DBQuery.php");
include_once("utils/url/URLParameter.php");

/**
 * Store > Options: a card for each option with its values as tags - the main options (every product), the options
 * of each class, the options of a single product. In a card: rename, add values (several at once, separated by
 * commas), remove a value, move the option up or down, remove it. ?pclsID= or ?prodID= show that class or product
 * only (the Options action of the classes and of the products). The order of the values: the parameters page.
 */
class OptionsBoard extends StoreBoard
{
    const string SCOPE_MAIN = "main";
    const string SCOPE_CLASS = "class";
    const string SCOPE_PRODUCT = "product";

    protected int $pclsID = 0;
    protected int $prodID = 0;

    public function __construct()
    {
        parent::__construct();
        $this->pclsID = max(0, (int)($_GET["pclsID"] ?? 0));
        $this->prodID = max(0, (int)($_GET["prodID"] ?? 0));
    }

    protected function getContentTitle(): string
    {
        return "Options";
    }

    public function setup(TemplateConfig $config): void
    {
        parent::setup($config);
        $config->title = tr("Options");
        $config->clearNavigation = ($this->pclsID < 1 && $this->prodID < 1);
    }

    /**
     * The options: voID => array("voID", "name", "scope", "pclsID", "prodID", "owner" => class or product name,
     * "position", "values" => voID => array("value", "used" => products sold in it))
     */
    protected function options() : array
    {
        $select = SQLSelect::Table("variant_options vo");
        $select->columns("vo.voID", "vo.parentID", "vo.option_name", "vo.option_value", "vo.pclsID", "vo.prodID", "vo.position");
        $select->alias("(SELECT COUNT(*) FROM product_variants pv WHERE pv.voID = vo.voID)", "used");
        $select->alias("(SELECT pc.class_name FROM product_classes pc WHERE pc.pclsID = vo.pclsID)", "class_name");
        $select->alias("(SELECT p.product_name FROM products p WHERE p.prodID = vo.prodID)", "product_name");
        $select->order("vo.position", OrderDirection::ASC);
        $select->order("vo.voID", OrderDirection::ASC);
        $query = new SelectQuery($select, "voID");
        $query->exec();
        $options = array();
        $values = array();
        while ($row = $query->next()) {
            if (!is_null($row["parentID"])) {
                $values[] = $row;
                continue;
            }
            $scope = !is_null($row["prodID"]) ? OptionsBoard::SCOPE_PRODUCT : (!is_null($row["pclsID"]) ? OptionsBoard::SCOPE_CLASS : OptionsBoard::SCOPE_MAIN);
            $options[(int)$row["voID"]] = array("voID" => (int)$row["voID"], "name" => (string)$row["option_name"], "scope" => $scope,
                                                 "pclsID" => (int)$row["pclsID"], "prodID" => (int)$row["prodID"],
                                                 "owner" => (string)($row["product_name"] ?? $row["class_name"] ?? ""),
                                                 "position" => (int)$row["position"], "values" => array());
        }
        $query->free();
        foreach ($values as $row) {
            $parentID = (int)$row["parentID"];
            if (!isset($options[$parentID])) continue;
            $options[$parentID]["values"][(int)$row["voID"]] = array("value" => (string)$row["option_value"], "used" => (int)$row["used"]);
        }
        return $options;
    }

    /**
     * The option '$voID' (not a value) - an exception when there is none
     */
    protected function option(int $voID) : array
    {
        $bean = new VariantOptionsBean();
        $row = $bean->getResult("voID", (string)$voID, "voID", "parentID", "option_name", "pclsID", "prodID", "position");
        if (!is_array($row) || !is_null($row["parentID"])) throw new Exception(tr("The option is not found"));
        return $row;
    }

    /**
     * Add the values of the text (separated by commas or new lines) to the option - the ones it does not have yet;
     * the number added
     */
    protected function addValues(array $option, string $text) : int
    {
        $bean = new VariantOptionsBean();
        $have = array();
        $query = $bean->query("voID", "option_value");
        $query->stmt->where()->match("parentID", (int)$option["voID"]);
        $query->exec();
        while ($row = $query->next()) $have[mb_strtolower((string)$row["option_value"])] = true;
        $query->free();
        //all checked before the first is added
        SingleScriptValidator::Check($text);
        $added = 0;
        foreach (preg_split('/[,\n\r]+/u', $text) as $value) {
            $value = mb_substr(trim(preg_replace('/\s+/u', ' ', $value)), 0, 255);
            if ($value === "" || isset($have[mb_strtolower($value)])) continue;
            $bean->insert(array("parentID" => (int)$option["voID"], "option_name" => (string)$option["option_name"], "option_value" => $value,
                                "pclsID" => is_null($option["pclsID"]) ? null : (int)$option["pclsID"],
                                "prodID" => is_null($option["prodID"]) ? null : (int)$option["prodID"]));
            $have[mb_strtolower($value)] = true;
            $added++;
        }
        return $added;
    }

    /**
     * An option of this name in the same place (main, the class, the product) - other than '$voID'
     */
    protected function nameTaken(string $name, ?int $pclsID, ?int $prodID, int $voID = 0) : bool
    {
        $bean = new VariantOptionsBean();
        $query = $bean->query("voID");
        $query->stmt->where()->match("parentID", null);
        $query->stmt->where()->match("option_name", $name);
        $query->stmt->where()->match("pclsID", $pclsID);
        $query->stmt->where()->match("prodID", $prodID);
        $query->exec();
        $taken = false;
        while ($row = $query->next()) {
            if ((int)$row["voID"] !== $voID) $taken = true;
        }
        $query->free();
        return $taken;
    }

    protected function action(string $action, array $args): string
    {
        $bean = new VariantOptionsBean();
        $id = (int)($args[0] ?? 0);

        if ($action === "add") {
            $scope = (string)($args[0] ?? "");
            $owner = (int)($args[1] ?? 0);
            if ($scope === OptionsBoard::SCOPE_CLASS && $owner < 1) $owner = (int)($_POST["pclsID"] ?? 0);
            $pclsID = null;
            $prodID = null;
            if ($scope === OptionsBoard::SCOPE_CLASS) {
                if (!is_array((new ProductClassesBean())->getResult("pclsID", (string)$owner, "pclsID"))) throw new Exception(tr("Choose a class"));
                $pclsID = $owner;
            }
            else if ($scope === OptionsBoard::SCOPE_PRODUCT) {
                if (!is_array((new ProductsBean())->getResult("prodID", (string)$owner, "prodID"))) throw new Exception(tr("The product is not found"));
                $prodID = $owner;
            }
            else if ($scope !== OptionsBoard::SCOPE_MAIN) {
                throw new Exception("Unknown scope");
            }
            $name = self::Name("option_name");
            if ($this->nameTaken($name, $pclsID, $prodID)) throw new Exception(tr("There is an option with this name already"));
            $voID = $bean->insert(array("parentID" => null, "option_name" => $name, "option_value" => null, "pclsID" => $pclsID, "prodID" => $prodID));
            $this->addValues($this->option($voID), (string)($_POST["option_values"] ?? ""));
            return tr("The option is added");
        }

        $option = $this->option($id);

        if ($action === "values") {
            $added = $this->addValues($option, (string)($_POST["values_" . $id] ?? ""));
            if ($added < 1) throw new Exception(tr("Type the values to add - separated by commas"));
            return "";
        }
        if ($action === "unvalue") {
            $value = $bean->getResult("voID", (string)(int)($args[1] ?? 0), "voID", "parentID");
            if (!is_array($value) || (int)$value["parentID"] !== $id) throw new Exception(tr("The value is not found"));
            $bean->delete((int)$value["voID"]);
            return "";
        }
        if ($action === "rename") {
            $name = self::Name("name_" . $id);
            if ($name === (string)$option["option_name"]) return "";
            $pclsID = is_null($option["pclsID"]) ? null : (int)$option["pclsID"];
            $prodID = is_null($option["prodID"]) ? null : (int)$option["prodID"];
            if ($this->nameTaken($name, $pclsID, $prodID, $id)) throw new Exception(tr("There is an option with this name already"));
            //the option and its values carry the name
            $update = SQLUpdate::Table($bean->table());
            $update->set("option_name", $name);
            $update->where()->expression("voID = :voID OR parentID = :parentID");
            $update->bind(":voID", $id);
            $update->bind(":parentID", $id);
            $query = new DBQuery();
            $query->exec($update);
            return tr("The option is renamed");
        }
        if ($action === "delete") {
            $bean->delete($id);
            return tr("The option is removed");
        }
        if ($action === "up" || $action === "down") {
            //swap the positions with the option before or after it in its place
            $options = array_values(array_filter($this->options(), fn(array $o) => $o["scope"] === $this->scopeOf($option)
                && $o["pclsID"] === (int)$option["pclsID"] && $o["prodID"] === (int)$option["prodID"]));
            $index = array_search($id, array_column($options, "voID"), true);
            if ($index === false) return "";
            $other = $options[$index + (($action === "up") ? -1 : 1)] ?? null;
            if (is_null($other)) return "";
            $a = (int)$option["position"];
            $b = $other["position"];
            if ($a === $b) $b = $a + (($action === "up") ? -1 : 1);
            $bean->update($id, array("position" => $b));
            $bean->update($other["voID"], array("position" => $a));
            return "";
        }
        throw new Exception("Unknown action");
    }

    protected function scopeOf(array $row) : string
    {
        return !is_null($row["prodID"]) ? OptionsBoard::SCOPE_PRODUCT : (!is_null($row["pclsID"]) ? OptionsBoard::SCOPE_CLASS : OptionsBoard::SCOPE_MAIN);
    }

    protected function html(): string
    {
        $options = $this->options();
        $groups = array();
        foreach ($options as $option) {
            $key = $option["scope"] . ":" . (($option["scope"] === OptionsBoard::SCOPE_CLASS) ? $option["pclsID"] : $option["prodID"]);
            if ($option["scope"] === OptionsBoard::SCOPE_MAIN) $key = OptionsBoard::SCOPE_MAIN . ":0";
            $groups[$key][] = $option;
        }

        $all = Module::PathURL("/store/options");
        $html = "";

        if ($this->pclsID > 0 || $this->prodID > 0) {
            $scope = ($this->prodID > 0) ? OptionsBoard::SCOPE_PRODUCT : OptionsBoard::SCOPE_CLASS;
            $owner = ($this->prodID > 0) ? $this->prodID : $this->pclsID;
            $title = $this->ownerName($scope, $owner);
            if ($title === "") throw new Exception(tr("The product is not found"));
            $html .= "<p class='help'>" . self::E(($scope === OptionsBoard::SCOPE_PRODUCT) ? tr("The options of this product only - the main options and the options of its class are on the page of all the options.")
                    : tr("The options of the products of this class - the main options are for every product.")) . " <a href='" . self::E($all->toString()) . "'>" . self::E(tr("All the options")) . "</a>";
            if ($scope === OptionsBoard::SCOPE_PRODUCT) {
                $variants = Module::PathURL("/store/products/variants");
                $variants->add(new URLParameter("prodID", (string)$owner));
                $html .= " · <a href='" . self::E($variants->toString()) . "'>" . self::E(tr("The variants of the product")) . "</a>";
            }
            $html .= "</p>";
            $html .= $this->section($scope, $owner, $title, $groups[$scope . ":" . $owner] ?? array());
            return $html;
        }

        $html .= "<p class='help'>" . self::E(tr("The options a product can be sold in (size, colour) and their values. The main options are for every product, the options of a class for the products of the class. Which values each product is sold in and their prices: the Variants of the product.")) . "</p>";
        $html .= $this->section(OptionsBoard::SCOPE_MAIN, 0, tr("Main options"), $groups[OptionsBoard::SCOPE_MAIN . ":0"] ?? array());

        $classes = array();
        $bean = new ProductClassesBean();
        $query = $bean->query("pclsID", "class_name");
        $query->stmt->order("class_name", OrderDirection::ASC);
        $query->exec();
        while ($row = $query->next()) $classes[(int)$row["pclsID"]] = (string)$row["class_name"];
        $query->free();

        $free = array();
        foreach ($classes as $pclsID => $name) {
            if (isset($groups[OptionsBoard::SCOPE_CLASS . ":" . $pclsID])) {
                $html .= $this->section(OptionsBoard::SCOPE_CLASS, $pclsID, tr("Class") . ": " . $name, $groups[OptionsBoard::SCOPE_CLASS . ":" . $pclsID]);
            }
            else {
                $free[$pclsID] = $name;
            }
        }
        if (count($free) > 0) {
            $choices = "<option value=''>" . self::E(tr("Class")) . "</option>";
            foreach ($free as $pclsID => $name) $choices .= "<option value='" . $pclsID . "'>" . self::E($name) . "</option>";
            $html .= "<h2 class='section'>" . self::E(tr("Options of another class")) . "</h2>";
            $html .= "<div class='card'>" . self::Form("<select name='pclsID' aria-label='" . self::E(tr("Class")) . "'>" . $choices . "</select>"
                    . $this->addInputs() . self::Button("add:" . OptionsBoard::SCOPE_CLASS . ":0", tr("Add option")), "") . "</div>";
        }

        foreach ($groups as $key => $list) {
            if (!str_starts_with($key, OptionsBoard::SCOPE_PRODUCT . ":")) continue;
            $prodID = (int)substr($key, strlen(OptionsBoard::SCOPE_PRODUCT) + 1);
            $html .= $this->section(OptionsBoard::SCOPE_PRODUCT, $prodID, tr("Product") . ": " . $list[0]["owner"], $list, false);
        }
        return $html;
    }

    protected function ownerName(string $scope, int $owner) : string
    {
        if ($scope === OptionsBoard::SCOPE_CLASS) {
            return tr("Class") . ": " . (string)((new ProductClassesBean())->getResult("pclsID", (string)$owner, "class_name")["class_name"] ?? "");
        }
        $row = (new ProductsBean())->getResult("prodID", (string)$owner, "product_name");
        return is_array($row) ? tr("Product") . ": " . (string)$row["product_name"] : "";
    }

    protected function addInputs() : string
    {
        return "<input type='text' name='option_name' maxlength='255' placeholder='" . self::E(tr("Option name, e.g. Size")) . "' aria-label='" . self::E(tr("Option name")) . "'>"
            . "<input type='text' name='option_values' placeholder='" . self::E(tr("Values, e.g. S, M, L")) . "' aria-label='" . self::E(tr("Values")) . "'>";
    }

    /**
     * A section of options: its title, the cards, the form adding an option there
     */
    protected function section(string $scope, int $owner, string $title, array $options, bool $add = true) : string
    {
        $anchor = "s-" . $scope . "-" . $owner;
        $html = "<h2 class='section' id='" . self::E($anchor) . "'>" . self::E($title);
        if ($scope !== OptionsBoard::SCOPE_MAIN && ($this->pclsID < 1 && $this->prodID < 1)) {
            $url = Module::PathURL("/store/options");
            $url->add(new URLParameter(($scope === OptionsBoard::SCOPE_CLASS) ? "pclsID" : "prodID", (string)$owner));
            $html .= "<a href='" . self::E($url->toString()) . "'>" . self::E(tr("only these")) . "</a>";
        }
        $html .= "</h2>";
        $html .= "<div class='grid'>";
        $count = count($options);
        foreach ($options as $index => $option) {
            $html .= $this->card($option, $index === 0, $index === $count - 1);
        }
        if ($add || $count < 1) {
            $html .= "<div class='card add'><div class='head'><strong>" . self::E(tr("New option")) . "</strong></div>"
                . self::Form($this->addInputs() . self::Button("add:" . $scope . ":" . $owner, tr("Add option")), $anchor) . "</div>";
        }
        $html .= "</div>";
        return $html;
    }

    protected function card(array $option, bool $first, bool $last) : string
    {
        $voID = $option["voID"];
        $anchor = "o" . $voID;
        $used = array_sum(array_column($option["values"], "used"));
        $html = "<div class='card scope-" . self::E($option["scope"]) . "' id='" . $anchor . "'>";
        $html .= "<form method='post' class='head'><input type='hidden' name='anchor' value='" . $anchor . "'>"
            . "<strong class='name'>" . self::E($option["name"]) . "</strong>"
            . "<span class='badge'>" . self::E(tr("%s values", (string)count($option["values"]))) . "</span>"
            . "<span class='actions'>"
            . (!$first ? self::Button("up:" . $voID, "↑", "ColorButton link", "", tr("Move up")) : "")
            . (!$last ? self::Button("down:" . $voID, "↓", "ColorButton link", "", tr("Move down")) : "")
            . "</span></form>";

        $html .= "<form method='post' class='chips'><input type='hidden' name='anchor' value='" . $anchor . "'>";
        if (count($option["values"]) < 1) $html .= "<span class='none'>" . self::E(tr("No values yet")) . "</span>";
        foreach ($option["values"] as $valueID => $value) {
            $confirm = ($value["used"] > 0) ? tr("%s products are sold in '%s' - they will lose this value. Remove it?", (string)$value["used"], $value["value"]) : "";
            $html .= "<span class='tag'>" . self::E($value["value"])
                . (($value["used"] > 0) ? " <span class='unit'>(" . $value["used"] . ")</span>" : "")
                . self::Button("unvalue:" . $voID . ":" . $valueID, "×", "", $confirm, tr("Remove") . " " . $value["value"]) . "</span>";
        }
        $html .= "</form>";

        $html .= self::Form("<input type='text' name='values_" . $voID . "' placeholder='" . self::E(tr("Add values, separated by commas")) . "' aria-label='" . self::E(tr("Add values")) . "'>"
            . self::Button("values:" . $voID, tr("Add")), $anchor);

        $order = Module::PathURL("/store/options/parameters");
        $order->add(new URLParameter("voID", (string)$voID));
        $confirm = ($used > 0) ? tr("The option and its values are removed from %s variants of products. Remove it?", (string)$used) : tr("Remove the option and its values?");
        $html .= "<details class='more'><summary>" . self::E(tr("More")) . "</summary>"
            . self::Form("<input type='text' name='name_" . $voID . "' value='" . self::E($option["name"]) . "' maxlength='255' aria-label='" . self::E(tr("Option name")) . "'>"
                . self::Button("rename:" . $voID, tr("Rename")), $anchor)
            . "<div class='inline'><a class='ColorButton link' href='" . self::E($order->toString()) . "'>" . self::E(tr("Order of the values")) . "</a>"
            . self::Form(self::Button("delete:" . $voID, tr("Remove the option"), "ColorButton", $confirm), "", "")
            . "</div></details>";
        $html .= "</div>";
        return $html;
    }
}
