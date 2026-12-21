<?php
include_once("deploy/SiteDeployment.php");
include_once("storage/ImageStorageObject.php");
include_once("store/utils/ProductCombinations.php");
include_once("store/beans/BrandsBean.php");
include_once("store/beans/SectionsBean.php");
include_once("store/beans/AttributesBean.php");
include_once("store/beans/ProductClassesBean.php");
include_once("store/beans/ProductClassAttributesBean.php");
include_once("store/beans/VariantOptionsBean.php");
include_once("store/beans/ProductsBean.php");
include_once("store/beans/ProductPhotosBean.php");
include_once("store/beans/ProductClassAttributeValuesBean.php");
include_once("store/beans/ProductSectionsBean.php");
include_once("store/beans/ProductFeaturesBean.php");
include_once("store/beans/ProductVariantsBean.php");
include_once("store/beans/ProductVariantPhotosBean.php");
include_once("store/beans/ProductCategoryPhotosBean.php");
include_once("store/beans/ContactAddressesBean.php");

/**
 * The catalog of a store manifest's seed - checked (Check) and written into the database once (Seed): what is
 * there already (a brand, a class, a product by its name in its category) is kept, never replaced.
 *
 *   "brands"   => array("Перо" => "Малко издателство", "Северен вятър" => ""),     //name => summary
 *   "sections" => array("Нови", "Промоции"),                                       //on the home page, in this order
 *   "options"  => array("Опаковка" => array("Стандартна", "Подаръчна")),           //the main options: any product
 *   "classes"  => array("Дреха" => array(
 *       "attributes" => array("Материя", "Тегло" => "г"),                          //a name, or name => its unit
 *       "options"    => array("Размер" => array("S", "M", "L")),                  //the options of the class
 *   )),
 *   "category_photos" => array("Книги" => array("seed/catalog/books.webp")),       //category path => photos
 *   "addresses" => array(array("city" => "София", "address" => "ул. Примерна 1", "phone" => "0888 000 000",
 *       "email" => "info@...", "working_hours" => "Пн - Пт 9:00 - 18:00", "map_url" => "https://...",
 *       "footer" => true)),                                                        //Content > Addresses
 *   "products" => array(array(
 *       "name" => "Тениска Планина", "category" => "Дрехи/Тениски", "brand" => "Северен вятър", "class" => "Дреха",
 *       "price" => 34.90, "promo_price" => 29.90, "stock" => 20, "sections" => array("Нови"),
 *       "description" => "<p>...</p>", "features" => array("100% памук"), "attributes" => array("Материя" => "памук"),
 *       "photos" => array("seed/catalog/tee.webp"),
 *       "options"  => array("Надпис" => array("Без", "С име")),                     //the product's own options
 *       "variants" => array(                                                       //the values it is sold in
 *           "Размер" => array("S", "M", "L"),                                       //an option of the product, its
 *           "Цвят"   => array("Бял" => array("seed/catalog/tee-bial.webp")),         //class or a main one; a value
 *           "Корица" => array("Твърда" => array("price" => 5.00)),                  //=> its photos, or its photos
 *       ),                                                                         //and the amount it adds
 *   )),
 */
class StoreSeed
{
    //the seed entries of the store (SiteManifest::$LayerSeedKeys)
    const array KEYS = array("brands", "sections", "options", "classes", "category_photos", "products", "addresses");

    //the fields of a seed address (ContactAddressesBean)
    const array ADDRESS_FIELDS = array("city", "address", "phone", "email", "working_hours", "map_url", "footer");

    const array PRODUCT_KEYS = array("name", "category", "brand", "class", "price", "promo_price", "stock", "sections",
                                     "description", "features", "attributes", "photos", "options", "variants",
                                     "seo_title", "seo_description", "combinations");

    /**
     * The photo files of the seed (the deploy copies them with the manifest)
     * @return string[]
     */
    public static function Files(SiteManifest $manifest) : array
    {
        $files = array();
        foreach ($manifest->seed["category_photos"] ?? array() as $photos) {
            foreach ((array)$photos as $file) $files[] = (string)$file;
        }
        foreach ($manifest->seed["products"] ?? array() as $product) {
            foreach ((array)($product["photos"] ?? array()) as $file) $files[] = (string)$file;
            foreach ((array)($product["variants"] ?? array()) as $values) {
                foreach (StoreSeed::Values((array)$values) as $photos) {
                    foreach ($photos as $file) $files[] = (string)$file;
                }
            }
        }
        return array_values(array_unique($files));
    }

    /**
     * The values of an option list of the seed: value => its photos ("S", or "Бял" => array(files))
     * @return array<string, string[]>
     */
    public static function Values(array $values) : array
    {
        return array_map(fn(array $data) => $data["photos"], StoreSeed::ValueData($values));
    }

    /**
     * The values of an option list with their photos and the amount they add to the price: value =>
     * array("photos" => files, "price" => amount). A value is "S", "Бял" => array(files) or
     * "XXL" => array("price" => 2.00, "photos" => array(files))
     * @return array<string, array{photos: string[], price: float}>
     */
    public static function ValueData(array $values) : array
    {
        $result = array();
        foreach ($values as $key => $value) {
            if (is_int($key)) {
                $result[trim((string)$value)] = array("photos" => array(), "price" => 0.0);
                continue;
            }
            $value = (array)$value;
            $data = array("photos" => array(), "price" => 0.0);
            if (array_key_exists("photos", $value) || array_key_exists("price", $value)) {
                $data["photos"] = array_map("strval", (array)($value["photos"] ?? array()));
                if (isset($value["price"]) && !is_numeric($value["price"])) throw new Exception("manifest seed value '$key': the price is a number");
                $data["price"] = round((float)($value["price"] ?? 0), 2);
            }
            else {
                $data["photos"] = array_map("strval", $value);
            }
            $result[trim((string)$key)] = $data;
        }
        return $result;
    }

    /**
     * The catalog of the seed is consistent: the brands, classes, sections and categories a product names are in the
     * seed, its attributes are of its class, its variants are values of its own options, of its class or main ones
     * @param SiteManifest $manifest
     * @param string[] $categories the category paths of the seed ("Книги/Романи")
     * @throws Exception
     */
    public static function Check(SiteManifest $manifest, array $categories) : void
    {
        $seed = $manifest->seed;
        $list = function (string $name, mixed $value) : array {
            if (!is_array($value)) throw new Exception("manifest seed '$name': a list");
            return $value;
        };
        StoreSeed::CheckAddresses($seed["addresses"] ?? array());

        $brands = array();
        foreach ($list("brands", $seed["brands"] ?? array()) as $name => $summary) {
            $name = is_int($name) ? (string)$summary : (string)$name;
            if (trim($name) === "" || mb_strlen($name) > 255) throw new Exception("manifest seed brand '$name': a name");
            $brands[] = trim($name);
        }
        $sections = array();
        foreach ($list("sections", $seed["sections"] ?? array()) as $title) {
            if (!is_string($title) || trim($title) === "" || mb_strlen($title) > 32) throw new Exception("manifest seed section '$title': a title of 1 to 32 characters");
            $sections[] = trim($title);
        }
        $options = function (string $where, mixed $options) : array {
            if (!is_array($options)) throw new Exception("manifest seed $where options: option name => its values");
            $result = array();
            foreach ($options as $name => $values) {
                if (!is_string($name) || trim($name) === "" || !is_array($values) || count($values) < 1) {
                    throw new Exception("manifest seed $where option '$name': a name => its values");
                }
                $result[trim($name)] = array_keys(StoreSeed::Values($values));
            }
            return $result;
        };
        $main = $options("main", $seed["options"] ?? array());
        $classes = array();
        foreach ($list("classes", $seed["classes"] ?? array()) as $name => $class) {
            if (!is_string($name) || trim($name) === "" || !is_array($class)) throw new Exception("manifest seed class '$name': a name => attributes, options");
            $unknown = array_diff(array_keys($class), array("attributes", "options"));
            if (count($unknown) > 0) throw new Exception("manifest seed class '$name': attributes, options - not " . implode(", ", $unknown));
            $attributes = array();
            foreach ($list("class '$name' attributes", $class["attributes"] ?? array()) as $key => $value) {
                $attributes[] = trim(is_int($key) ? (string)$value : (string)$key);
            }
            $classes[trim($name)] = array("attributes" => $attributes, "options" => $options("class '$name'", $class["options"] ?? array()));
        }
        foreach ($list("category_photos", $seed["category_photos"] ?? array()) as $path => $photos) {
            if (!in_array((string)$path, $categories, true)) throw new Exception("manifest seed category_photos '$path': no such category in the seed");
            foreach ((array)$photos as $file) SiteManifest::CheckSeedFile((string)$file);
        }

        $names = array();
        foreach ($list("products", $seed["products"] ?? array()) as $product) {
            if (!is_array($product) || trim((string)($product["name"] ?? "")) === "") throw new Exception("manifest seed 'products': each a name");
            $name = trim((string)$product["name"]);
            $unknown = array_diff(array_keys($product), StoreSeed::PRODUCT_KEYS);
            if (count($unknown) > 0) throw new Exception("manifest seed product '$name': " . implode(", ", StoreSeed::PRODUCT_KEYS) . " - not " . implode(", ", $unknown));
            $category = (string)($product["category"] ?? "");
            if (!in_array($category, $categories, true)) throw new Exception("manifest seed product '$name': its category '$category' is not in the seed");
            if (isset($names["$category/$name"])) throw new Exception("manifest seed product '$name': twice in '$category'");
            $names["$category/$name"] = true;
            if (!is_numeric($product["price"] ?? null) || (float)$product["price"] <= 0) throw new Exception("manifest seed product '$name': a price above 0");
            if (isset($product["promo_price"]) && (!is_numeric($product["promo_price"]) || (float)$product["promo_price"] >= (float)$product["price"])) {
                throw new Exception("manifest seed product '$name': promo_price below the price");
            }
            if (isset($product["stock"]) && (!is_int($product["stock"]) || $product["stock"] < 0)) throw new Exception("manifest seed product '$name': stock - a count");
            if (isset($product["brand"]) && !in_array((string)$product["brand"], $brands, true)) throw new Exception("manifest seed product '$name': the brand '{$product["brand"]}' is not in the seed");
            foreach ((array)($product["sections"] ?? array()) as $section) {
                if (!in_array((string)$section, $sections, true)) throw new Exception("manifest seed product '$name': the section '$section' is not in the seed");
            }
            $class = null;
            if (isset($product["class"])) {
                $class = $classes[(string)$product["class"]] ?? null;
                if (is_null($class)) throw new Exception("manifest seed product '$name': the class '{$product["class"]}' is not in the seed");
            }
            foreach ((array)($product["attributes"] ?? array()) as $attribute => $value) {
                if (is_null($class) || !in_array((string)$attribute, $class["attributes"], true)) {
                    throw new Exception("manifest seed product '$name': the attribute '$attribute' is not one of its class");
                }
                if (!is_scalar($value)) throw new Exception("manifest seed product '$name': the attribute '$attribute' - a value");
            }
            foreach ((array)($product["features"] ?? array()) as $feature) {
                if (!is_string($feature) || trim($feature) === "") throw new Exception("manifest seed product '$name': each feature a text");
            }
            foreach ((array)($product["photos"] ?? array()) as $file) SiteManifest::CheckSeedFile((string)$file);
            //the options of the product: its own, its class, the main ones (the first that has the name)
            $own = $options("product '$name'", $product["options"] ?? array());
            $available = $own + ($class["options"] ?? array()) + $main;
            foreach ((array)($product["variants"] ?? array()) as $option => $values) {
                if (!isset($available[$option])) throw new Exception("manifest seed product '$name': the variant '$option' is not an option of it, of its class or a main one");
                foreach (StoreSeed::Values((array)$values) as $value => $photos) {
                    if (!in_array($value, $available[$option], true)) throw new Exception("manifest seed product '$name': '$value' is not a value of the option '$option'");
                    foreach ($photos as $file) SiteManifest::CheckSeedFile($file);
                }
            }
            //the stock per combination: options of its variants; 'stocks' keyed by the values in that order ("M/Черен")
            if (isset($product["combinations"])) {
                $combinations = (array)$product["combinations"];
                $names = array_map("strval", (array)($combinations["options"] ?? array()));
                if (count($names) < 1) throw new Exception("manifest seed product '$name': combinations - the options");
                foreach ($names as $option) {
                    if (!isset(((array)($product["variants"] ?? array()))[$option])) throw new Exception("manifest seed product '$name': combinations - '$option' is not one of its variants");
                }
                foreach ((array)($combinations["stocks"] ?? array()) as $key => $stock) {
                    if (count(explode("/", (string)$key)) !== count($names) || !is_int($stock) || $stock < 0) {
                        throw new Exception("manifest seed product '$name': combinations - the stock of '$key' (values of " . implode("/", $names) . " => pieces)");
                    }
                }
            }
        }
    }

    /**
     * The addresses of the seed: a list, each with a city or an address, only the known fields
     * @throws Exception
     */
    public static function CheckAddresses(mixed $addresses) : void
    {
        if (!is_array($addresses)) throw new Exception("manifest seed 'addresses': a list");
        foreach ($addresses as $index => $address) {
            if (!is_array($address)) throw new Exception("manifest seed address $index: an array of " . implode(", ", StoreSeed::ADDRESS_FIELDS));
            $unknown = array_diff(array_keys($address), StoreSeed::ADDRESS_FIELDS);
            if (count($unknown) > 0) throw new Exception("manifest seed address $index: " . implode(", ", StoreSeed::ADDRESS_FIELDS) . " - not " . implode(", ", $unknown));
            if (trim((string)($address["city"] ?? "")) === "" && trim((string)($address["address"] ?? "")) === "") throw new Exception("manifest seed address $index: a city or an address");
        }
    }

    /**
     * The catalog in the --validate summary
     * @return string[] the lines
     */
    public static function Summary(SiteManifest $manifest) : array
    {
        $seed = $manifest->seed;
        $lines = array();
        $names = fn(array $values) : string => implode(", ", array_map(fn($key, $value) => is_int($key) ? (string)$value : (string)$key, array_keys($values), $values));
        if (count($seed["brands"] ?? array()) > 0) $lines[] = "brands: " . $names($seed["brands"]);
        if (count($seed["sections"] ?? array()) > 0) $lines[] = "sections: " . implode(", ", $seed["sections"]);
        foreach ($seed["addresses"] ?? array() as $address) {
            $lines[] = "address: " . trim(implode(", ", array_filter(array((string)($address["city"] ?? ""), (string)($address["address"] ?? ""))))) . (!empty($address["footer"]) ? " (in the page footer)" : "");
        }
        foreach ($seed["options"] ?? array() as $option => $values) $lines[] = "main option '$option': " . implode(", ", array_keys(StoreSeed::Values($values)));
        foreach ($seed["classes"] ?? array() as $class => $data) {
            $options = array_map(fn($option, $values) => "$option (" . implode(", ", array_keys(StoreSeed::Values($values))) . ")", array_keys($data["options"] ?? array()), $data["options"] ?? array());
            $lines[] = "class '$class': attributes " . $names($data["attributes"] ?? array()) . (count($options) > 0 ? "; options " . implode(", ", $options) : "");
        }
        foreach ($seed["products"] ?? array() as $product) {
            $variants = array_map(fn($option, $values) => "$option: " . implode("/", array_map(
                fn($value, $data) => $value . (($data["price"] != 0.0) ? sprintf(" (%+0.2f)", $data["price"]) : ""),
                array_keys(StoreSeed::ValueData((array)$values)), StoreSeed::ValueData((array)$values))),
                array_keys($product["variants"] ?? array()), $product["variants"] ?? array());
            $lines[] = "product '{$product["name"]}' - {$product["category"]}, " . $product["price"] . (isset($product["promo_price"]) ? " (" . $product["promo_price"] . ")" : "")
                . (count($variants) > 0 ? "; " . implode("; ", $variants) : "")
                . (isset($product["combinations"]) ? "; stock per " . implode(" + ", (array)$product["combinations"]["options"]) : "");
        }
        return $lines;
    }

    protected string $baseDir;
    //the category paths of the seed => catID
    protected array $categories;
    protected Closure $say;

    /**
     * @param string $baseDir the folder the seed files are relative to
     * @param array $categories category path => catID (the seeded categories)
     * @param Closure $say fn(string $what, int $added, int $present)
     */
    public function __construct(string $baseDir, array $categories, Closure $say)
    {
        $this->baseDir = $baseDir;
        $this->categories = $categories;
        $this->say = $say;
    }

    /**
     * The catalog of the seed into the database - once: what is there is kept
     * @throws Exception
     */
    public function seed(SiteManifest $manifest) : void
    {
        $seed = $manifest->seed;

        $brands = new BrandsBean();
        $added = $present = 0;
        foreach ($seed["brands"] ?? array() as $name => $summary) {
            if (is_int($name)) [$name, $summary] = array((string)$summary, "");
            $this->find($brands, array("brand_name" => trim((string)$name)), array("summary" => (string)$summary, "home_visible" => 1), $added, $present);
        }
        $this->say("brands", $added, $present);

        $sections = new SectionsBean();
        $sectionIDs = array();
        $added = $present = 0;
        foreach ($seed["sections"] ?? array() as $title) {
            $sectionIDs[$title] = $this->find($sections, array("section_title" => trim($title)), array("home_visible" => 1), $added, $present);
        }
        $this->say("sections", $added, $present);

        //the options: the main ones (pclsID and prodID null), those of a class, those of a product
        $voptions = new VariantOptionsBean();
        $optionIDs = function (array $options, array $scope) use ($voptions) : array {
            $ids = array();
            foreach ($options as $option => $values) {
                $optionID = $this->find($voptions, array("option_name" => $option, "parentID" => null) + $scope);
                foreach (array_keys(StoreSeed::Values($values)) as $value) {
                    $ids[$option][$value] = $this->find($voptions, array("option_name" => $option, "option_value" => $value, "parentID" => $optionID) + $scope);
                }
            }
            return $ids;
        };
        $main = $optionIDs($seed["options"] ?? array(), array("pclsID" => null, "prodID" => null));

        $attributes = new AttributesBean();
        $classes = new ProductClassesBean();
        $classAttributes = new ProductClassAttributesBean();
        $classIDs = $classOptions = $pcaIDs = array();
        $added = $present = 0;
        foreach ($seed["classes"] ?? array() as $class => $data) {
            $pclsID = $this->find($classes, array("class_name" => $class), array(), $added, $present);
            $classIDs[$class] = $pclsID;
            foreach ($data["attributes"] ?? array() as $key => $value) {
                [$name, $unit] = is_int($key) ? array((string)$value, "") : array((string)$key, (string)$value);
                $attrID = $this->find($attributes, array("name" => $name), array("unit" => $unit));
                $pcaIDs[$class][$name] = $this->find($classAttributes, array("pclsID" => $pclsID, "attrID" => $attrID));
            }
            $classOptions[$class] = $optionIDs($data["options"] ?? array(), array("pclsID" => $pclsID, "prodID" => null));
        }
        $this->say("classes", $added, $present);

        $products = new ProductsBean();
        $photos = new ProductPhotosBean();
        $values = new ProductClassAttributeValuesBean();
        $productSections = new ProductSectionsBean();
        $features = new ProductFeaturesBean();
        $variants = new ProductVariantsBean();
        $variantPhotos = new ProductVariantPhotosBean();
        $added = $present = 0;
        foreach ($seed["products"] ?? array() as $product) {
            $name = trim((string)$product["name"]);
            $catID = $this->categories[(string)$product["category"]];
            if ($this->exists($products, array("product_name" => $name, "catID" => $catID))) {
                $present++;
                continue;
            }
            $class = isset($product["class"]) ? (string)$product["class"] : null;
            $prodID = $products->insert(array(
                "product_name" => $name, "catID" => $catID, "visible" => 1, "insert_date" => date("Y-m-d H:i:s"),
                "brand_name" => isset($product["brand"]) ? (string)$product["brand"] : null,
                "pclsID" => is_null($class) ? null : $classIDs[$class],
                "price" => (float)$product["price"], "promo_price" => (float)($product["promo_price"] ?? 0),
                "stock_amount" => (int)($product["stock"] ?? 0),
                "product_description" => (string)($product["description"] ?? ""),
                "seo_title" => (string)($product["seo_title"] ?? ""), "seo_description" => (string)($product["seo_description"] ?? ""),
            ));
            $added++;
            foreach ((array)($product["photos"] ?? array()) as $file) {
                $photos->insert(array("prodID" => $prodID, "photo" => $this->photo($file), "caption" => ""));
            }
            foreach ((array)($product["attributes"] ?? array()) as $attribute => $value) {
                $values->insert(array("prodID" => $prodID, "pcaID" => $pcaIDs[$class][$attribute], "value" => (string)$value));
            }
            foreach ((array)($product["sections"] ?? array()) as $section) {
                $productSections->insert(array("prodID" => $prodID, "secID" => $sectionIDs[$section]));
            }
            foreach ((array)($product["features"] ?? array()) as $feature) {
                $features->insert(array("prodID" => $prodID, "feature" => trim($feature)));
            }
            //the values it is sold in - of its own options, its class's, the main ones
            $available = $optionIDs((array)($product["options"] ?? array()), array("pclsID" => null, "prodID" => $prodID))
                + (is_null($class) ? array() : $classOptions[$class]) + $main;
            foreach ((array)($product["variants"] ?? array()) as $option => $list) {
                foreach (StoreSeed::ValueData((array)$list) as $value => $data) {
                    $pvID = $variants->insert(array("prodID" => $prodID, "voID" => $available[$option][$value],
                                                    "variant_price" => $data["price"]));
                    foreach ($data["photos"] as $file) {
                        $variantPhotos->insert(array("pvID" => $pvID, "photo" => $this->photo($file)));
                    }
                }
            }
            //the stock per combination - each the default 'stock', the listed ones their own
            if (isset($product["combinations"])) {
                $combinations = (array)$product["combinations"];
                $names = array_map("strval", (array)$combinations["options"]);
                ProductCombinations::Generate($prodID, $names);
                $default = max(0, (int)($combinations["stock"] ?? 0));
                $stocks = (array)($combinations["stocks"] ?? array());
                $rows = array();
                foreach (ProductCombinations::Load($prodID) as $pcmID => $combination) {
                    $key = implode("/", array_map(fn($option) => $combination["values"][$option] ?? "", $names));
                    $rows[$pcmID] = array("stock" => (int)($stocks[$key] ?? $default), "sku" => "");
                }
                ProductCombinations::Save($prodID, $rows);
            }
        }
        $this->say("products", $added, $present);

        $categoryPhotos = new ProductCategoryPhotosBean();
        $added = $present = 0;
        foreach ($seed["category_photos"] ?? array() as $path => $files) {
            $catID = $this->categories[(string)$path];
            if ($this->exists($categoryPhotos, array("catID" => $catID))) {
                $present++;
                continue;
            }
            foreach ((array)$files as $file) {
                $categoryPhotos->insert(array("catID" => $catID, "photo" => $this->photo($file), "caption" => ""));
                $added++;
            }
        }
        $this->say("category photos", $added, $present);

        //the addresses (Content > Addresses) - one by its city and address
        $addresses = new ContactAddressesBean();
        $added = $present = 0;
        foreach ($seed["addresses"] ?? array() as $address) {
            $values = array();
            foreach (StoreSeed::ADDRESS_FIELDS as $field) {
                if (!array_key_exists($field, $address)) continue;
                $values[$field] = ($field === "footer") ? (empty($address[$field]) ? 0 : 1) : trim((string)$address[$field]);
            }
            $this->find($addresses, array("city" => $values["city"] ?? "", "address" => $values["address"] ?? ""), array_diff_key($values, array("city" => 1, "address" => 1)), $added, $present);
        }
        $this->say("addresses", $added, $present);
    }

    protected function say(string $what, int $added, int $present) : void
    {
        ($this->say)($what, $added, $present);
    }

    /**
     * The photo of the seed file '$file' as the storage keeps it (a serialized ImageStorageObject)
     * @throws Exception
     */
    protected function photo(string $file) : string
    {
        $path = $this->baseDir . "/" . $file;
        if (!is_file($path)) throw new Exception("seed file '$file' not found in $this->baseDir");
        $image = new ImageStorageObject();
        $image->setData((string)file_get_contents($path));
        $image->setFilename(basename($file));
        return serialize($image);
    }

    /**
     * A row matching '$columns' (null: IS NULL) is there
     */
    protected function exists(DBTableBean $bean, array $columns) : bool
    {
        return SiteDeployment::SeedFind($bean, $columns) > 0;
    }

    /**
     * The key of the row matching '$columns' - inserted with '$values' when there is none
     */
    protected function find(DBTableBean $bean, array $columns, array $values = array(), int &$added = 0, int &$present = 0) : int
    {
        $id = SiteDeployment::SeedFind($bean, $columns);
        if ($id > 0) {
            $present++;
            return $id;
        }
        $added++;
        return $bean->insert(array_filter($columns, fn($value) => !is_null($value)) + $values);
    }
}
