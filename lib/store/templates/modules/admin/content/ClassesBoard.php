<?php
include_once("store/templates/modules/admin/content/StoreBoard.php");
include_once("store/beans/ProductClassesBean.php");
include_once("store/beans/ProductClassAttributesBean.php");
include_once("store/beans/AttributesBean.php");
include_once("sql/SQLSelect.php");
include_once("iterators/SelectQuery.php");
include_once("utils/url/URLParameter.php");

/**
 * Store > Classes: a card for each class - its attributes (the labels its products are described with: a book's
 * pages, a shirt's fabric) as tags, adding one (of the attributes or a new one), its options (Store > Options), the
 * number of its products; renaming, removing a class without products. Then the attributes: their units, the
 * classes using them, renaming, removing the unused ones.
 */
class ClassesBoard extends StoreBoard
{
    protected function getContentTitle(): string
    {
        return "Classes";
    }

    public function setup(TemplateConfig $config): void
    {
        parent::setup($config);
        $config->title = tr("Classes");
        $config->clearNavigation = true;
    }

    /**
     * The classes: pclsID => array("pclsID", "name", "products", "attributes" => pcaID => array("attrID", "name",
     * "unit", "filled" => products with a value), "options" => voID => name)
     */
    protected function classes() : array
    {
        $classes = array();
        $select = SQLSelect::Table("product_classes pc");
        $select->columns("pc.pclsID", "pc.class_name");
        $select->alias("(SELECT COUNT(*) FROM products p WHERE p.pclsID = pc.pclsID)", "products");
        $select->order("pc.class_name", OrderDirection::ASC);
        $query = new SelectQuery($select, "pclsID");
        $query->exec();
        while ($row = $query->next()) {
            $classes[(int)$row["pclsID"]] = array("pclsID" => (int)$row["pclsID"], "name" => (string)$row["class_name"],
                                                   "products" => (int)$row["products"], "attributes" => array(), "options" => array());
        }
        $query->free();

        $select = SQLSelect::Table("product_class_attributes pca JOIN attributes a ON a.attrID = pca.attrID");
        $select->columns("pca.pcaID", "pca.pclsID", "a.attrID", "a.name", "a.unit");
        $select->alias("(SELECT COUNT(*) FROM product_class_attribute_values pcav WHERE pcav.pcaID = pca.pcaID AND pcav.value IS NOT NULL AND pcav.value <> '')", "filled");
        $select->order("pca.pcaID", OrderDirection::ASC);
        $query = new SelectQuery($select, "pcaID");
        $query->exec();
        while ($row = $query->next()) {
            $pclsID = (int)$row["pclsID"];
            if (!isset($classes[$pclsID])) continue;
            $classes[$pclsID]["attributes"][(int)$row["pcaID"]] = array("attrID" => (int)$row["attrID"], "name" => (string)$row["name"],
                                                                         "unit" => (string)$row["unit"], "filled" => (int)$row["filled"]);
        }
        $query->free();

        $select = SQLSelect::Table("variant_options vo");
        $select->columns("vo.voID", "vo.pclsID", "vo.option_name");
        $select->where()->expression("vo.parentID IS NULL AND vo.pclsID IS NOT NULL AND vo.prodID IS NULL");
        $select->order("vo.position", OrderDirection::ASC);
        $query = new SelectQuery($select, "voID");
        $query->exec();
        while ($row = $query->next()) {
            $pclsID = (int)$row["pclsID"];
            if (isset($classes[$pclsID])) $classes[$pclsID]["options"][(int)$row["voID"]] = (string)$row["option_name"];
        }
        $query->free();
        return $classes;
    }

    /**
     * The attributes: attrID => array("attrID", "name", "unit", "classes" => the number of classes using it)
     */
    protected function attributes() : array
    {
        $result = array();
        $select = SQLSelect::Table("attributes a");
        $select->columns("a.attrID", "a.name", "a.unit");
        $select->alias("(SELECT COUNT(*) FROM product_class_attributes pca WHERE pca.attrID = a.attrID)", "classes");
        $select->order("a.name", OrderDirection::ASC);
        $query = new SelectQuery($select, "attrID");
        $query->exec();
        while ($row = $query->next()) {
            $result[(int)$row["attrID"]] = array("attrID" => (int)$row["attrID"], "name" => (string)$row["name"],
                                                  "unit" => (string)$row["unit"], "classes" => (int)$row["classes"]);
        }
        $query->free();
        return $result;
    }

    protected function classRow(int $pclsID) : array
    {
        $row = (new ProductClassesBean())->getResult("pclsID", (string)$pclsID, "pclsID", "class_name");
        if (!is_array($row)) throw new Exception(tr("The class is not found"));
        return $row;
    }

    /**
     * The attribute named '$name' - made when there is none ('$unit' its unit then)
     */
    protected function attributeID(string $name, string $unit) : int
    {
        $bean = new AttributesBean();
        $row = $bean->getResult("name", $name, "attrID");
        if (is_array($row)) return (int)$row["attrID"];
        return $bean->insert(array("name" => $name, "unit" => ($unit === "") ? null : $unit));
    }

    protected function action(string $action, array $args): string
    {
        $id = (int)($args[0] ?? 0);

        if ($action === "add_class") {
            $name = self::Name("class_name");
            $bean = new ProductClassesBean();
            if (is_array($bean->getResult("class_name", $name, "pclsID"))) throw new Exception(tr("There is a class with this name already"));
            $bean->insert(array("class_name" => $name));
            return tr("The class is added");
        }
        if ($action === "rename_class") {
            $this->classRow($id);
            $name = self::Name("class_name_" . $id);
            $bean = new ProductClassesBean();
            $other = $bean->getResult("class_name", $name, "pclsID");
            if (is_array($other) && (int)$other["pclsID"] !== $id) throw new Exception(tr("There is a class with this name already"));
            $bean->update($id, array("class_name" => $name));
            return tr("The class is renamed");
        }
        if ($action === "delete_class") {
            $this->classRow($id);
            $classes = $this->classes();
            if (($classes[$id]["products"] ?? 0) > 0) throw new Exception(tr("The class has products - move them to another class first"));
            //its attributes go with it (the table does not cascade), its options cascade
            $pca = new ProductClassAttributesBean();
            $pca->deleteRef("pclsID", (string)$id);
            (new ProductClassesBean())->delete($id);
            return tr("The class is removed");
        }
        if ($action === "add_attribute") {
            $this->classRow($id);
            $attrID = (int)($_POST["attrID_" . $id] ?? 0);
            $typed = trim((string)($_POST["attribute_" . $id] ?? ""));
            if ($typed !== "") {
                $attrID = $this->attributeID(self::Name("attribute_" . $id), mb_substr(trim((string)($_POST["unit_" . $id] ?? "")), 0, 255));
            }
            else if (!isset($this->attributes()[$attrID])) {
                throw new Exception(tr("Choose an attribute or type a new one"));
            }
            $pca = new ProductClassAttributesBean();
            $query = $pca->query("pcaID");
            $query->stmt->where()->match("pclsID", $id);
            $query->stmt->where()->match("attrID", $attrID);
            $query->exec();
            $have = (bool)$query->next();
            $query->free();
            if ($have) throw new Exception(tr("The class has this attribute already"));
            $pca->insert(array("pclsID" => $id, "attrID" => $attrID));
            return "";
        }
        if ($action === "remove_attribute") {
            $pca = new ProductClassAttributesBean();
            $row = $pca->getResult("pcaID", (string)$id, "pcaID");
            if (!is_array($row)) throw new Exception(tr("The attribute is not found"));
            $pca->delete($id);
            return "";
        }
        if ($action === "edit_attribute") {
            $bean = new AttributesBean();
            if (!is_array($bean->getResult("attrID", (string)$id, "attrID"))) throw new Exception(tr("The attribute is not found"));
            $name = self::Name("attr_name_" . $id);
            $other = $bean->getResult("name", $name, "attrID");
            if (is_array($other) && (int)$other["attrID"] !== $id) throw new Exception(tr("There is an attribute with this name already"));
            $unit = mb_substr(trim((string)($_POST["attr_unit_" . $id] ?? "")), 0, 255);
            $bean->update($id, array("name" => $name, "unit" => ($unit === "") ? null : $unit));
            return tr("The attribute is saved");
        }
        if ($action === "delete_attribute") {
            $attributes = $this->attributes();
            if (!isset($attributes[$id])) throw new Exception(tr("The attribute is not found"));
            if ($attributes[$id]["classes"] > 0) throw new Exception(tr("A class uses the attribute - remove it from the class first"));
            (new AttributesBean())->delete($id);
            return tr("The attribute is removed");
        }
        if ($action === "add_attribute_only") {
            $name = self::Name("attr_name");
            if (is_array((new AttributesBean())->getResult("name", $name, "attrID"))) throw new Exception(tr("There is an attribute with this name already"));
            $this->attributeID($name, mb_substr(trim((string)($_POST["attr_unit"] ?? "")), 0, 255));
            return tr("The attribute is added");
        }
        throw new Exception("Unknown action");
    }

    protected function html(): string
    {
        $classes = $this->classes();
        $attributes = $this->attributes();

        $html = "<p class='help'>" . self::E(tr("A class groups products described the same way: its attributes are the fields of its products (a book: pages, publisher; a shirt: fabric), its options what they are sold in (size, colour). A product has one class.")) . "</p>";
        $html .= "<h2 class='section' id='classes'>" . self::E(tr("Classes")) . "</h2><div class='grid'>";
        foreach ($classes as $class) $html .= $this->card($class, $attributes);
        $html .= "<div class='card add'><div class='head'><strong>" . self::E(tr("New class")) . "</strong></div>"
            . self::Form("<input type='text' name='class_name' maxlength='255' placeholder='" . self::E(tr("Class name, e.g. Book")) . "' aria-label='" . self::E(tr("Class name")) . "'>"
                . self::Button("add_class", tr("Add class")), "classes") . "</div>";
        $html .= "</div>";

        $html .= "<h2 class='section' id='attributes'>" . self::E(tr("Attributes")) . "</h2>";
        $html .= "<p class='help'>" . self::E(tr("The attributes of all the classes - one can be in several classes. Its unit is shown after the value (pages, g, cm).")) . "</p>";
        $html .= "<div class='card'><div class='chips'>";
        if (count($attributes) < 1) $html .= "<span class='none'>" . self::E(tr("No attributes yet")) . "</span>";
        foreach ($attributes as $attribute) {
            $html .= "<details class='tag-edit'><summary class='tag link'>" . self::E($attribute["name"])
                . (($attribute["unit"] !== "") ? " <span class='unit'>" . self::E($attribute["unit"]) . "</span>" : "")
                . " <span class='unit'>· " . self::E(tr("%s classes", (string)$attribute["classes"])) . "</span></summary>"
                . self::Form("<input type='text' name='attr_name_" . $attribute["attrID"] . "' value='" . self::E($attribute["name"]) . "' maxlength='255' aria-label='" . self::E(tr("Name")) . "'>"
                    . "<input type='text' name='attr_unit_" . $attribute["attrID"] . "' value='" . self::E($attribute["unit"]) . "' maxlength='255' placeholder='" . self::E(tr("Unit")) . "' aria-label='" . self::E(tr("Unit")) . "'>"
                    . self::Button("edit_attribute:" . $attribute["attrID"], tr("Save"))
                    . (($attribute["classes"] < 1) ? self::Button("delete_attribute:" . $attribute["attrID"], tr("Remove"), "ColorButton", tr("Remove the attribute?")) : ""), "attributes")
                . "</details>";
        }
        $html .= "</div>";
        $html .= self::Form("<input type='text' name='attr_name' maxlength='255' placeholder='" . self::E(tr("New attribute, e.g. Pages")) . "' aria-label='" . self::E(tr("Name")) . "'>"
            . "<input type='text' name='attr_unit' maxlength='255' placeholder='" . self::E(tr("Unit")) . "' aria-label='" . self::E(tr("Unit")) . "'>"
            . self::Button("add_attribute_only", tr("Add attribute")), "attributes");
        $html .= "</div>";
        return $html;
    }

    protected function card(array $class, array $attributes) : string
    {
        $pclsID = $class["pclsID"];
        $anchor = "c" . $pclsID;
        $html = "<div class='card scope-class' id='" . $anchor . "'>";
        $html .= "<div class='head'><strong class='name'>" . self::E($class["name"]) . "</strong>"
            . "<span class='badge'>" . self::E(tr("%s products", (string)$class["products"])) . "</span></div>";

        $html .= "<h3>" . self::E(tr("Attributes")) . "</h3>";
        $html .= "<form method='post' class='chips'><input type='hidden' name='anchor' value='" . $anchor . "'>";
        if (count($class["attributes"]) < 1) $html .= "<span class='none'>" . self::E(tr("No attributes yet")) . "</span>";
        foreach ($class["attributes"] as $pcaID => $attribute) {
            $confirm = ($attribute["filled"] > 0) ? tr("%s products of the class lose their '%s'. Remove it from the class?", (string)$attribute["filled"], $attribute["name"]) : "";
            $html .= "<span class='tag'>" . self::E($attribute["name"])
                . (($attribute["unit"] !== "") ? " <span class='unit'>" . self::E($attribute["unit"]) . "</span>" : "")
                . self::Button("remove_attribute:" . $pcaID, "×", "", $confirm, tr("Remove") . " " . $attribute["name"]) . "</span>";
        }
        $html .= "</form>";

        $used = array_column($class["attributes"], "attrID");
        $choices = "<option value=''>" . self::E(tr("Attribute")) . "</option>";
        foreach ($attributes as $attrID => $attribute) {
            if (in_array($attrID, $used, true)) continue;
            $choices .= "<option value='" . $attrID . "'>" . self::E($attribute["name"] . (($attribute["unit"] !== "") ? " (" . $attribute["unit"] . ")" : "")) . "</option>";
        }
        $html .= self::Form("<select name='attrID_" . $pclsID . "' aria-label='" . self::E(tr("Attribute")) . "'>" . $choices . "</select>"
            . "<input type='text' name='attribute_" . $pclsID . "' maxlength='255' placeholder='" . self::E(tr("or a new one")) . "' aria-label='" . self::E(tr("New attribute")) . "'>"
            . "<input type='text' name='unit_" . $pclsID . "' maxlength='255' class='unit' placeholder='" . self::E(tr("Unit")) . "' aria-label='" . self::E(tr("Unit")) . "'>"
            . self::Button("add_attribute:" . $pclsID, tr("Add")), $anchor);

        $options = Module::PathURL("/store/options");
        $options->add(new URLParameter("pclsID", (string)$pclsID));
        $html .= "<h3>" . self::E(tr("Options")) . "</h3><div class='chips'>";
        foreach ($class["options"] as $name) $html .= "<a class='tag link' href='" . self::E($options->toString()) . "'>" . self::E($name) . "</a>";
        $html .= "<a class='ColorButton link' href='" . self::E($options->toString()) . "'>" . self::E((count($class["options"]) > 0) ? tr("Edit") : tr("Add options")) . "</a></div>";

        $remove = ($class["products"] < 1) ? self::Form(self::Button("delete_class:" . $pclsID, tr("Remove the class"), "ColorButton", tr("Remove the class, its attributes and options?")), "", "")
            : "<span class='muted'>" . self::E(tr("A class with products can not be removed")) . "</span>";
        $html .= "<details class='more'><summary>" . self::E(tr("More")) . "</summary>"
            . self::Form("<input type='text' name='class_name_" . $pclsID . "' value='" . self::E($class["name"]) . "' maxlength='255' aria-label='" . self::E(tr("Class name")) . "'>"
                . self::Button("rename_class:" . $pclsID, tr("Rename")), $anchor)
            . "<div class='inline'>" . $remove . "</div></details>";
        $html .= "</div>";
        return $html;
    }
}
