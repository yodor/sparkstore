<?php
include_once("templates/content/BeanList.php");
include_once("store/beans/ProductVariantsBean.php");
include_once("store/beans/ProductsBean.php");
include_once("store/beans/ProductClassesBean.php");
include_once("store/beans/VariantOptionsBean.php");
include_once("store/forms/processors/ProductVariantsProcessor.php");
include_once("components/TextComponent.php");
include_once("pages/SparkPage.php");
include_once("storage/StorageItem.php");
include_once("store/utils/ProductCombinations.php");
include_once("store/beans/ProductVariantPhotosBean.php");
include_once("sql/SQLSelect.php");
include_once("iterators/SelectQuery.php");
include_once("utils/url/URLParameter.php");

/**
 * The variants of the product from Template::Condition() (ProductsBean) - two forms:
 * - the values: a card for each option the product can use (its class's, its own, the main ones): the values as
 *   toggles, then for each value it is sold in the amount it adds to the price and its photos; one Save
 * - the stock per combination: the options to combine, then a table of the pieces - sizes down, colours across for
 *   two options, a list otherwise - and the codes (SKU)
 * The list of the bean stays for the page (its actions); it is not shown.
 */
class ProductVariantsList extends BeanList
{
    protected int $prodID = -1;

    protected Container $container;

    protected ?TableView $table = null;

    public function setup(TemplateConfig $config): void
    {
        $condition = Template::Condition();
        if (is_null($condition)) throw new Exception("Product condition not set");
        $this->prodID = (int)$condition->getID();

        $bean = new ProductVariantsBean();
        $config->iterator = $bean->queryProduct($this->prodID);
        $config->listFields = array("option_name" => "Option Name", "option_value" => "Option Value", "variant_price" => "Adds to the price");

        parent::setup($config);
    }

    public function processInput(): void
    {
        parent::processInput();
        if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") return;

        if (isset($_POST["variants_save"])) {
            $this->processValues();
        }
        else if (isset($_POST["combinations"])) {
            $this->processCombinations();
        }
        else {
            return;
        }
        header("Location: " . SparkPage::Instance()->currentURL()->toString());
        exit;
    }

    /**
     * The values form: the amounts of the kept values, then the values (removed / added), then the combinations made
     * again of the same options (a new value gets its combinations, a removed one loses them; the others keep their
     * stock)
     */
    protected function processValues() : void
    {
        try {
            $this->storePrices((array)($_POST["variant_price"] ?? array()));

            $voIDs = array();
            foreach ($_POST as $name => $values) {
                if (!str_starts_with((string)$name, "voID_") || !is_array($values)) continue;
                foreach (array_keys($values) as $voID) $voIDs[] = (int)$voID;
            }
            $allowed = array();
            foreach ($this->options() as $option) $allowed = array_merge($allowed, array_keys($option["values"]));
            $voIDs = array_values(array_intersect($voIDs, $allowed));

            $combinationOptions = ProductCombinations::OptionNames(ProductCombinations::Load($this->prodID));
            $processor = new ProductVariantsProcessor($this->prodID);
            $processor->storeValues($voIDs);
            if (count($combinationOptions) > 0) ProductCombinations::Generate($this->prodID, $combinationOptions);
            Session::SetAlert(tr("The variants are saved"));
        }
        catch (Exception $e) {
            Session::SetAlert($e->getMessage());
        }
    }

    /**
     * The combinations form: make them of the chosen options, save their stock and codes, remove them
     */
    protected function processCombinations() : void
    {
        try {
            $action = (string)$_POST["combinations"];
            if ($action === "generate") {
                $names = array_map("strval", (array)($_POST["combination_options"] ?? array()));
                if (count($names) < 1) throw new Exception(tr("Choose the options of the combinations"));
                $count = ProductCombinations::Generate($this->prodID, $names);
                Session::SetAlert(tr("Combinations: %s", (string)$count));
            }
            else if ($action === "save") {
                ProductCombinations::Save($this->prodID, (array)($_POST["combination"] ?? array()));
                Session::SetAlert(tr("The stock is saved"));
            }
            else if ($action === "clear") {
                ProductCombinations::Clear($this->prodID);
                Session::SetAlert(tr("The combinations are removed - the stock is the product's"));
            }
        }
        catch (Exception $e) {
            Session::SetAlert($e->getMessage());
        }
    }

    /**
     * The amounts of the values of this product: pvID => amount ('' or 0 - none)
     * @param array<int|string, mixed> $prices
     */
    protected function storePrices(array $prices) : void
    {
        $bean = new ProductVariantsBean();
        foreach ($prices as $pvID => $price) {
            $price = str_replace(",", ".", trim((string)$price));
            if ($price === "") $price = "0";
            if (!is_numeric($price)) throw new Exception(tr("Incorrect amount: %s", $price));
            $row = $bean->getResult($bean->key(), (string)(int)$pvID, "prodID", "variant_price");
            if (!is_array($row) || (int)$row["prodID"] !== $this->prodID) continue;
            if (round((float)$row["variant_price"], 2) === round((float)$price, 2)) continue;
            $bean->update((int)$pvID, array("variant_price" => round((float)$price, 2)));
        }
    }

    /**
     * The options the product can use, in the order of the product page (its class's, its own, the main ones):
     * array of array("voID", "name", "scope" => class|product|main, "values" => voID => value)
     */
    protected function options() : array
    {
        $products = new ProductsBean();
        $pclsID = (int)($products->getByID($this->prodID, "pclsID")["pclsID"] ?? 0);

        $bean = new VariantOptionsBean();
        $query = $bean->query("voID", "parentID", "option_name", "option_value", "pclsID", "prodID", "position");
        $query->stmt->where()->expression("(pclsID IS NULL AND prodID IS NULL) OR prodID = :prodID" . (($pclsID > 0) ? " OR pclsID = :pclsID" : ""));
        $query->stmt->bind(":prodID", $this->prodID);
        if ($pclsID > 0) $query->stmt->bind(":pclsID", $pclsID);
        $query->stmt->order("position", OrderDirection::ASC);
        $query->stmt->order("voID", OrderDirection::ASC);
        $query->exec();
        $options = array();
        $values = array();
        while ($row = $query->next()) {
            if (is_null($row["parentID"])) {
                $scope = !is_null($row["pclsID"]) ? "class" : (!is_null($row["prodID"]) ? "product" : "main");
                $options[(int)$row["voID"]] = array("voID" => (int)$row["voID"], "name" => (string)$row["option_name"],
                                                     "scope" => $scope, "values" => array());
            }
            else {
                $values[] = $row;
            }
        }
        $query->free();
        foreach ($values as $row) {
            $parentID = (int)$row["parentID"];
            if (isset($options[$parentID])) $options[$parentID]["values"][(int)$row["voID"]] = (string)$row["option_value"];
        }
        $order = array("class" => 0, "product" => 1, "main" => 2);
        uasort($options, fn(array $a, array $b) => $order[$a["scope"]] <=> $order[$b["scope"]]);
        return $options;
    }

    /**
     * The values the product is sold in: voID => array("pvID", "price", "photos" => pvpID[])
     */
    protected function variants() : array
    {
        $result = array();
        $bean = new ProductVariantsBean();
        $query = $bean->query("pvID", "voID", "variant_price");
        $query->stmt->where()->match("prodID", $this->prodID);
        $query->exec();
        while ($row = $query->next()) {
            $result[(int)$row["voID"]] = array("pvID" => (int)$row["pvID"], "price" => (float)$row["variant_price"], "photos" => array());
        }
        $query->free();
        $byPv = array();
        foreach ($result as $voID => $variant) $byPv[$variant["pvID"]] = $voID;
        //the photos of each value, in their gallery order
        $select = new SQLSelect();
        $select->from("product_variant_photos pvp")->join("product_variants pv")->on("pv.pvID = pvp.pvID");
        $select->columns("pvp.pvpID", "pvp.pvID");
        $select->where()->match("pv.prodID", $this->prodID);
        $select->order("pvp.position", OrderDirection::ASC);
        $query = new SelectQuery($select, "pvpID");
        $query->exec();
        while ($row = $query->next()) {
            $voID = $byPv[(int)$row["pvID"]] ?? null;
            if (!is_null($voID)) $result[$voID]["photos"][] = (int)$row["pvpID"];
        }
        $query->free();
        return $result;
    }

    public function initialize(): void
    {
        parent::initialize();
        $this->table = parent::tableView();

        $this->container = new Container(false);
        $this->container->setComponentClass("ProductVariants StoreCards");

        $options = $this->options();
        $variants = $this->variants();

        $values = new TextComponent("", "Values");
        $values->setTagName("div");
        $values->setContents($this->valuesForm($options, $variants));
        $this->container->items()->append($values);

        $stock = new TextComponent("", "Combinations");
        $stock->setTagName("div");
        $stock->setContents($this->stockForm($options, $variants));
        $this->container->items()->append($stock);

        $this->cmp = $this->container;
    }

    protected static function E(string $text) : string
    {
        return Spark::AttributeValue($text);
    }

    protected function galleryURL(int $pvID) : string
    {
        $url = Module::PathURL("/store/products/variants/gallery");
        $url->add(new URLParameter("prodID", (string)$this->prodID));
        $url->add(new URLParameter("pvID", (string)$pvID));
        return $url->toString();
    }

    protected function thumb(int $pvpID, int $size = 40) : string
    {
        $item = new StorageItem($pvpID, ProductVariantPhotosBean::class);
        return "<img src='" . self::E($item->hrefImage(ImageSize::Tiny->value, ImageSize::Tiny->value)->toString())
            . "' alt='' width='$size' height='$size' loading='lazy'>";
    }

    /**
     * A card for each option: its values as toggles, then the values it is sold in with their amount and photos
     */
    protected function valuesForm(array $options, array $variants) : string
    {
        $e = fn(string $text) : string => self::E($text);
        $classes = new ProductClassesBean();
        $products = new ProductsBean();
        $pclsID = (int)($products->getByID($this->prodID, "pclsID")["pclsID"] ?? 0);
        $className = ($pclsID > 0) ? (string)($classes->getResult($classes->key(), (string)$pclsID, "class_name")["class_name"] ?? "") : "";

        $html = "<p class='help'>" . $e(tr("Choose what the product is sold in: the values of each option as buttons; for the chosen ones the amount they add to the price and their photos.")) . "</p>";
        $html .= "<form method='post' class='values'><input type='hidden' name='variants_save' value='1'>";

        if (count($options) < 1) {
            $html .= "<p>" . $e(tr("No options - add them in Store > Options or to the class of the product")) . "</p>";
        }

        foreach ($options as $option) {
            $chosen = array_intersect_key($variants, $option["values"]);
            $badge = match ($option["scope"]) {
                "class" => tr("of the class %s", $className),
                "product" => tr("this product only"),
                default => tr("all products"),
            };
            $open = (count($chosen) > 0) ? " open" : "";
            $html .= "<details class='option scope-" . $option["scope"] . "'$open><summary>"
                . "<b class='name'>" . $e($option["name"]) . "</b> <span class='badge'>" . $e($badge) . "</span>"
                . "<span class='count'>" . ((count($chosen) > 0)
                    ? $e(tr("%s of %s values", (string)count($chosen), (string)count($option["values"])))
                    : $e(tr("not used - open to choose values"))) . "</span></summary>";

            $html .= "<div class='chips' role='group' aria-label='" . $e($option["name"]) . "'>";
            foreach ($option["values"] as $voID => $value) {
                $html .= "<label class='chip'><input type='checkbox' name='voID_" . $option["voID"] . "[$voID]' value='" . $e($value) . "'"
                    . (isset($variants[$voID]) ? " checked" : "") . "><span>" . $e($value) . "</span></label>";
            }
            $html .= "</div>";

            //an option of photos (a colour): the values without one say they show the main photo
            $withPhotos = count(array_filter($chosen, fn(array $variant) => count($variant["photos"]) > 0)) > 0;
            if (count($chosen) > 0) {
                $html .= "<table class='chosen'><thead><tr><th>" . $e(tr("Value")) . "</th><th>" . $e(tr("Adds to the price"))
                    . "</th><th>" . $e(tr("Photos")) . "</th></tr></thead><tbody>";
                foreach ($option["values"] as $voID => $value) {
                    if (!isset($variants[$voID])) continue;
                    $variant = $variants[$voID];
                    $photos = "";
                    foreach (array_slice($variant["photos"], 0, 3) as $pvpID) $photos .= $this->thumb($pvpID);
                    $count = count($variant["photos"]);
                    $photos .= " <a href='" . $e($this->galleryURL($variant["pvID"])) . "'>"
                        . $e(($count > 0) ? tr("Photos (%s)", (string)$count) : tr("+ photo")) . "</a>";
                    if ($count < 1 && $withPhotos) $photos = "<span class='none'>" . $e(tr("the main photo of the product")) . "</span>" . $photos;
                    $html .= "<tr><td>" . $e($value) . "</td><td><label class='price'>+ <input type='number' step='0.01' name='variant_price["
                        . $variant["pvID"] . "]' value='" . sprintf("%0.2f", $variant["price"]) . "' aria-label='"
                        . $e($value . ": " . tr("Adds to the price")) . "'></label></td><td class='photos'>" . $photos . "</td></tr>";
                }
                $html .= "</tbody></table>";
            }
            $html .= "</details>";
        }

        $html .= "<div class='bar'><span class='help'>" . $e(tr("A value added gets its row after the save; a value removed loses its photos and its stock.")) . "</span>"
            . "<button type='submit' class='ColorButton'>" . $e(tr("Save")) . "</button></div></form>";
        return $html;
    }

    /**
     * The stock per combination: the options to combine, then the pieces - a table for two options (the first down,
     * the second across), a list otherwise - and the codes
     */
    protected function stockForm(array $options, array $variants) : string
    {
        $e = fn(string $text) : string => self::E($text);
        $productOptions = ProductCombinations::Options($this->prodID);
        $combinations = ProductCombinations::Load($this->prodID, $productOptions);
        $chosen = ProductCombinations::OptionNames($combinations);
        $total = array_sum(array_map(fn(array $combination) => $combination["stock"], $combinations));
        $none = count(array_filter($combinations, fn(array $combination) => $combination["stock"] < 1));

        $html = "<h2>" . $e(tr("Stock per combination")) . "</h2>";
        if (count($combinations) > 0) {
            $html .= "<p class='summary'>" . $e(implode(" × ", $chosen)) . " · " . $e(tr("%s combinations", (string)count($combinations)))
                . " · <b>" . $e(tr("%s pcs.", (string)$total)) . "</b>" . (($none > 0) ? " · <span class='none'>" . $e(tr("%s not in stock", (string)$none)) . "</span>" : "") . "</p>";
        }
        else {
            $html .= "<p class='help'>" . $e(tr("For clothes: each size and colour with its own stock. Choose the options to combine - the product's stock becomes the sum of the combinations, the product page shows the ones not in stock, the cart takes only a combination in stock.")) . "</p>";
        }

        if (count($productOptions) < 1) {
            return $html . "<p>" . $e(tr("Choose the values of the options first")) . "</p>";
        }

        $html .= "<form method='post' class='options'><span>" . $e(tr("Combine:")) . "</span>";
        foreach ($productOptions as $name => $values) {
            $html .= "<label class='chip'><input type='checkbox' name='combination_options[]' value='" . $e($name) . "'"
                . (in_array($name, $chosen, true) ? " checked" : "") . "><span>" . $e($name) . " (" . count($values) . ")</span></label>";
        }
        $html .= "<button type='submit' class='ColorButton' name='combinations' value='generate'>"
            . $e(count($combinations) > 0 ? tr("Make the combinations again") : tr("Make the combinations")) . "</button></form>";

        if (count($combinations) < 1) return $html;

        $html .= "<form method='post' class='stock'><input type='hidden' name='combinations' value='save'>";
        $html .= "<div class='tools'><label>" . $e(tr("All at")) . " <input type='number' min='0' step='1' value='3' class='fill' aria-label='"
            . $e(tr("Pieces for all")) . "'></label> <button type='button' class='ColorButton'"
            . " onclick=\"var n=this.form.querySelector('input.fill').value;this.form.querySelectorAll('input.pieces').forEach(function(i){i.value=n;});\">"
            . $e(tr("Fill in")) . "</button></div>";

        $stockInput = fn(array $combination) : string => "<input type='number' min='0' step='1' class='pieces' name='combination["
            . $combination["pcmID"] . "][stock]' value='" . (int)$combination["stock"] . "' aria-label='" . $e($combination["label"]) . "'>";

        if (count($chosen) === 2) {
            [$rowsName, $colsName] = $chosen;
            $rows = array_values($productOptions[$rowsName]);
            $cols = array_values($productOptions[$colsName]);
            $cell = array();
            foreach ($combinations as $combination) $cell[$combination["values"][$rowsName]][$combination["values"][$colsName]] = $combination;
            //the photo of each column value (a colour)
            $colPhoto = array();
            foreach ($productOptions[$colsName] as $voID => $value) {
                if (!empty($variants[$voID]["photos"])) $colPhoto[$value] = $variants[$voID]["photos"][0];
            }
            $html .= "<table class='matrix'><thead><tr><th class='corner'>" . $e($rowsName . " \\ " . $colsName) . "</th>";
            foreach ($cols as $col) {
                $html .= "<th>" . (isset($colPhoto[$col]) ? $this->thumb($colPhoto[$col], 36) : "") . "<span>" . $e($col) . "</span></th>";
            }
            $html .= "<th class='total'>" . $e(tr("Total")) . "</th></tr></thead><tbody>";
            $colTotals = array_fill_keys($cols, 0);
            foreach ($rows as $row) {
                $html .= "<tr><th>" . $e($row) . "</th>";
                $rowTotal = 0;
                foreach ($cols as $col) {
                    $combination = $cell[$row][$col] ?? null;
                    if (is_null($combination)) {
                        $html .= "<td>-</td>";
                        continue;
                    }
                    $rowTotal += $combination["stock"];
                    $colTotals[$col] += $combination["stock"];
                    $html .= "<td" . (($combination["stock"] < 1) ? " class='none'" : "") . ">" . $stockInput($combination) . "</td>";
                }
                $html .= "<td class='total'>" . $rowTotal . "</td></tr>";
            }
            $html .= "</tbody><tfoot><tr><th>" . $e(tr("Total")) . "</th>";
            foreach ($cols as $col) $html .= "<td class='total'>" . $colTotals[$col] . "</td>";
            $html .= "<td class='total'><b>" . $total . "</b></td></tr></tfoot></table>";
        }
        else {
            $html .= "<table class='list'><thead><tr><th>" . $e(tr("Combination")) . "</th><th>" . $e(tr("Stock Amount")) . "</th></tr></thead><tbody>";
            foreach ($combinations as $combination) {
                $html .= "<tr" . (($combination["stock"] < 1) ? " class='none'" : "") . "><td>" . $e($combination["label"]) . "</td><td>" . $stockInput($combination) . "</td></tr>";
            }
            $html .= "</tbody><tfoot><tr><td>" . $e(tr("Total")) . "</td><td><b>" . $total . "</b></td></tr></tfoot></table>";
        }

        //the codes - folded: most stores have none
        $codes = count(array_filter($combinations, fn(array $combination) => $combination["sku"] !== ""));
        $html .= "<details class='codes'" . (($codes > 0) ? " open" : "") . "><summary>" . $e(tr("Codes (SKU / barcode)")) . " · " . $codes . " / " . count($combinations) . "</summary>"
            . "<table class='list'><tbody>";
        foreach ($combinations as $combination) {
            $html .= "<tr><td>" . $e($combination["label"]) . "</td><td><input type='text' maxlength='64' name='combination[" . $combination["pcmID"]
                . "][sku]' value='" . $e($combination["sku"]) . "' aria-label='" . $e($combination["label"] . ": " . tr("Code (SKU / barcode)")) . "'></td></tr>";
        }
        $html .= "</tbody></table></details>";

        $html .= "<div class='bar'><button type='submit' class='ColorButton link' name='combinations' value='clear'"
            . " onclick=\"return confirm(" . $e(Spark::ScriptValue(tr("Remove the combinations? The stock becomes the product's own."))) . ")\">"
            . $e(tr("Remove the combinations")) . "</button>"
            . "<span class='help'>" . $e(tr("The stock of the product is their sum")) . "</span>"
            . "<button type='submit' class='ColorButton' name='combinations' value='save'>" . $e(tr("Save the stock")) . "</button></div></form>";
        return $html;
    }

    public function tableView(): TableView
    {
        return $this->table ?? parent::tableView();
    }

    public function fillPageActions(ActionCollection $collection): void
    {
    }

    protected function initItemActions(ActionCollection $act): void
    {
        $gallery = TemplateBeanContent::CreateAction("Photo Gallery", tr("Photo Gallery"), "gallery/");
        $gallery->getURL()->add(new DataParameter("pvID"));
        $act->append($gallery);
    }

    protected function getContentTitle(): string
    {
        return tr("Product Variants");
    }
}
