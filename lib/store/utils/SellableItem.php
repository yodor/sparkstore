<?php
include_once("objects/SparkObject.php");
include_once("store/utils/SellableDataParser.php");
include_once("store/utils/ProductCombinations.php");
include_once("store/beans/SellableProducts.php");
include_once("store/utils/ProductsSQL.php");
include_once("iterators/SelectQuery.php");

class SellableItem extends SparkObject
{

    protected int $prodID = -1;
    protected int $catID = -1;

    protected string $category_name = "";
    protected array $category_path = array();

    protected string $class_name = "";

    protected string $title = "";
    protected string $caption = "";
    protected string $brand_name = "";
    protected string $model = "";

    protected string $description = "";
    protected string $seoTitle = "";
    protected string $seoDescription = "";
    protected string $keywords = "";

    protected ?StorageItem $main_photo = NULL;

    protected int $width = -1;
    protected int $height = -1;

    //attr.name=>value
    protected array $attributes = array();

    //array of VariantItems
    protected array $variants = array();

    /**
     * The combinations of the values with a stock of their own (ProductCombinations) - empty: the product's stock
     * @var array<int, array>
     */
    protected array $combinations = array();

    protected PriceInfo $priceInfo;

    protected array $gallery = array();

    protected int $stock_amount = 0;

    protected array $data = array();

    protected static $defaultDataParser = null;

    public static function SetDefaultDataParser(SellableDataParser $parser): void
    {
        SellableItem::$defaultDataParser = $parser;
    }

    public static function GetDefaultDataParser(): SellableDataParser
    {
        if (is_null(SellableItem::$defaultDataParser)) {
            SellableItem::$defaultDataParser = new SellableDataParser();
        }
        return SellableItem::$defaultDataParser;
    }

    public static function Load(int $prodID): SellableItem
    {
        $bean = new SellableProducts();

        $qry = $bean->queryFull();
        $qry->setKey("prodID");

        $qry->stmt->where()->match("prodID", $prodID);
        $qry->stmt->group_by = "prodID";
        $qry->stmt->limit(1);
        //$qry->stmt->setMeta("SellableItem::Load");

        $qry->exec();
        if (!$result = $qry->nextResult()) {
            throw new Exception(tr("Product does not exist or is not accessible right now"));
        }
        $qry->free();

        $sellable = new SellableItem();
        SellableItem::GetDefaultDataParser()->parse($sellable, $result);
        return $sellable;
    }

    /**
     * The product '$prodID' also when it is not on sale (not visible) - the preview to an administrator: the site's
     * products select (ProductsSQL::withHidden), the same parser as Load()
     * @param int $prodID
     * @return SellableItem
     * @throws Exception the product does not exist
     */
    public static function Preview(int $prodID): SellableItem
    {
        //the site's select is set when the bean is made
        new SellableProducts();
        $select = SellableProducts::ProductsSelect();
        if (!($select instanceof ProductsSQL)) throw new Exception("The products select is not a ProductsSQL - no preview");

        $select = $select->withHidden();
        $select->where()->match("p.prodID", $prodID);
        $select->limit(1);

        $qry = new SelectQuery($select, "prodID");
        $qry->exec();
        if (!$result = $qry->nextResult()) {
            throw new Exception("Product does not exist");
        }
        $qry->free();

        $sellable = new SellableItem();
        SellableItem::GetDefaultDataParser()->parse($sellable, $result);
        return $sellable;
    }

    public function __construct()
    {
        parent::__construct();
        $this->priceInfo = new PriceInfo(0, 0, 0);
    }

    public function setData(string $key, string $value): void
    {
        $this->data[$key] = $value;
    }

    public function getData(string $key): string
    {
        return $this->data[$key];
    }

    public function setBrandName(string $brand_name): void
    {
        $this->brand_name = $brand_name;
    }

    public function getBrandName(): string
    {
        return $this->brand_name;
    }

    public function setCategoryName(string $category_name): void
    {
        $this->category_name = $category_name;
    }

    public function getCategoryName(): string
    {
        return $this->category_name;
    }

    public function getClassName(): string
    {
        return $this->class_name;
    }

    public function setClassName(string $class_name): void
    {
        $this->class_name = $class_name;
    }

    public function isClass(string $class_name): bool
    {
        return (strcmp($this->class_name, $class_name) === 0);
    }

    public function setCategoryPath(array $path_array) : void
    {
        $this->category_path = $path_array;
    }
    public function getCategoryPath(): array
    {
        return $this->category_path;
    }

    public function setModel(string $model): void
    {
        $this->model = $model;
    }

    public function getModel() : string
    {
        return $this->model;
    }

    public function setCategoryID(int $catID): void
    {
        $this->catID = $catID;
    }

    public function getCategoryID(): int
    {
        return $this->catID;
    }
    /**
     * The price of the product - with the amounts the chosen values of its options add (XXL +2.00; the cart, the
     * order, the fast order); the product page shows the base price and adds them as values are chosen
     */
    public function getPriceInfo() : PriceInfo
    {
        $addon = $this->variantsAddon();
        if ($addon == 0.0) return $this->priceInfo;
        $old = $this->priceInfo->getOldPrice();
        return new PriceInfo($this->priceInfo->getSellPrice() + $addon, ($old > 0) ? $old + $addon : $old,
                             $this->priceInfo->getDiscountPercent());
    }

    /**
     * The price without the amounts of the chosen values
     */
    public function getBasePriceInfo() : PriceInfo
    {
        return $this->priceInfo;
    }

    /**
     * The sum of the amounts the chosen values of the options add
     */
    public function variantsAddon() : float
    {
        $addon = 0.0;
        foreach ($this->variants as $vitem) {
            if ($vitem instanceof VariantItem) $addon += $vitem->selectedAddon();
        }
        return $addon;
    }

    public function setPriceInfo(PriceInfo $info): void
    {
        $this->priceInfo = $info;
    }

    public function setStockAmount(int $amount): void
    {
        $this->stock_amount = $amount;
    }

    public function getStockAmount() : int
    {
        return $this->stock_amount;
    }

    public function isPromotion() : bool
    {

        if ($this->priceInfo->getOldPrice()!=$this->priceInfo->getSellPrice() && $this->priceInfo->getOldPrice()>0) {
            return true;
        }

        return false;
    }

    /**
     * @return StorageItem
     */
    public function getMainPhoto() : ?StorageItem
    {
        return $this->main_photo;
    }
    public function setMainPhoto(StorageItem $sitem)
    {
        $this->main_photo = $sitem;
    }

    public function setProductID(int $prodID): void
    {
        $this->prodID = $prodID;
    }

    public function getProductID(): int
    {
        return $this->prodID;
    }

    public function getKeywords() : string
    {
        return  $this->keywords;
    }
    public function setKeywords(string $keywords): void
    {
        $this->keywords = $keywords;
    }
    public function setTitle(string $title): void
    {
        $this->title = $title;
    }
    public function getTitle() : string
    {
        return $this->title;
    }

    public function getDescription() : string
    {
        return $this->description;
    }
    public function setDescription(string $description) : void
    {
        $this->description = $description;
    }

    /**
     * The SEO title of the product (its <title>) - empty: the title rule of the details content
     * @return string
     */
    public function getSeoTitle() : string
    {
        return $this->seoTitle;
    }

    public function setSeoTitle(string $seoTitle) : void
    {
        $this->seoTitle = $seoTitle;
    }

    public function getSeoDescription() : string
    {
        return $this->seoDescription;
    }
    public function setSeoDescription(string $seoDescription) : void
    {
        $this->seoDescription = $seoDescription;
    }

    public function setAttribute(string $name, string $value) : void
    {
        $this->attributes[$name] = $value;
    }

    public function getAttributes() : array
    {
        return $this->attributes;
    }

    /**
     * Check presence and non-empty value of attribute with key '$name'
     * @param string $name
     * @return bool
     */
    public function hasAttribute(string $name) : bool
    {
        return isset($this->attributes[$name]) && $this->attributes[$name];
    }

    public function getAttribute(string $name) : ?string
    {
        return $this->attributes[$name] ?? null;
    }
    /**
     * Product photo gallery
     * @return array Array of StorageItems
     */
    public function galleryItems() : array
    {
        return $this->gallery;
    }

    public function addGalleryItem(StorageItem $sitem): void
    {
        $this->gallery[] = $sitem;
    }

    public function haveGalleryItems() : bool
    {
        return (count($this->gallery)>0);
    }

    public function setVariant(VariantItem $vitem): void
    {
        $this->variants[$vitem->getName()] = $vitem;
    }

    public function haveVariant(string $name) : bool
    {
        return array_key_exists($name, $this->variants);
    }

    public function getVariant(string $name) : VariantItem
    {
        if (!$this->haveVariant($name)) throw new Exception("Variant name '$name' not found");
        return $this->variants[$name];
    }

    public function getVariantNames() : array
    {
        return array_keys($this->variants);
    }

    /**
     * @param array<int, array> $combinations ProductCombinations::Load()
     */
    public function setCombinations(array $combinations) : void
    {
        $this->combinations = $combinations;
    }

    /**
     * @return array<int, array> the combinations with a stock of their own - empty without
     */
    public function getCombinations() : array
    {
        return $this->combinations;
    }

    /**
     * The chosen value of each option: option name => value (the options without a choice left out)
     * @return array<string, string>
     */
    public function selectedValues() : array
    {
        $result = array();
        foreach ($this->variants as $name => $vitem) {
            if (!($vitem instanceof VariantItem) || $vitem->getSelectedIndex() < 0) continue;
            $result[(string)$name] = $vitem->getSelected();
        }
        return $result;
    }

    /**
     * The combination of the chosen values - null without combinations or before all its options are chosen
     */
    public function selectedCombination() : ?array
    {
        if (count($this->combinations) < 1) return null;
        return ProductCombinations::Find($this->combinations, $this->selectedValues());
    }

    public function variantsCount() : int
    {
        return count(array_keys($this->variants));
    }

}