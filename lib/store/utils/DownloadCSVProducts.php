<?php
include_once("store/utils/StoreImageSize.php");
include_once("responders/RequestResponder.php");
include_once("components/Action.php");
include_once("storage/StorageItem.php");

include_once("store/beans/SellableProducts.php");
include_once("store/utils/SellableItem.php");
include_once("store/utils/ProductsSQL.php");
include_once("store/beans/ProductCategoriesBean.php");
include_once("storage/SparkHTTPResponse.php");

include_once("store/utils/url/ProductURL.php");
include_once("store/utils/url/CategoryURL.php");

abstract class ProductExporter {
    protected string $typeName = "";

    public function __construct()
    {

    }

    public abstract function getToolTipText() : string;

    public abstract function process() : void;

    public function getTypeName() : string
    {
        return $this->typeName;
    }

}

class ImagesExporter extends ProductExporter {

    public function __construct()
    {
        parent::__construct();
        $this->typeName = "images";
    }

    public function getToolTipText() : string
    {
        return tr("Download the photos of all products (ZIP)");
    }

    public function process() : void
    {

        //ini_set('max_execution_time', 300);

        $folderName = "catalog-images-".time();
        $zipName = $folderName.".zip";

        $folder = Spark::Get(Config::CACHE_PATH)."/".$folderName;
        if (!mkdir($folder)) {
            throw new Exception("Can not create export folder");
        }

        $select = SQLSelect::Table("product_photos");
        $select->columns("prodID");
        $select->columns("ppID");
        $select->columns("position");

        $select->order("prodID", OrderDirection::ASC);
        $select->order("position",OrderDirection::ASC);

        $qry = new SelectQuery($select);
        $qry->exec();

        while ($result = $qry->nextResult()) {
            $prodID = $result->get("prodID");
            $ppID = $result->get("ppID");
            $position = $result->get("position");

            $select1 = SQLSelect::Table("product_photos");
            $select1->columns("photo");
            $select1->where()->match("ppID", $ppID);

            $qry1 = new SelectQuery($select1);
            $qry1->exec();
            if ($result1 = $qry1->nextResult()) {
                $photo = $result1->get("photo");
                $photo = unserialize($photo);
                if ($photo instanceof ImageStorageObject) {
                    $current = new SparkFile();
                    $current->setPath($folder);
                    $current->setFilename($prodID."-".$ppID."-".$position.".webp");
                    $current->open("w");
                    $current->write($photo->data());
                    $current->close();
                }
                $photo = null;
                $result1 = null;
            }

            $qry1->free();

        }


        $zipFile = Spark::Get(Config::CACHE_PATH)."/".$zipName;

        try {
            $this->createZipUsingSystemCommand($folder, $zipFile);
        }
        catch (Exception $e) {
            throw $e;
        }
        finally {
            Spark::DeleteFolder($folder);
        }

        $file = new SparkFile();
        $file->setPath(Spark::Get(Config::CACHE_PATH));
        $file->setFilename($zipName);

        $resp = new SparkHTTPResponse();
        //admin export - never stored by browsers or proxies
        $resp->setCacheControl("private, no-store");
        $resp->sendFile($file);

        ignore_user_abort(true);
        register_shutdown_function(function () use($zipFile) {
            @unlink($zipFile);
        });
        exit;
    }

    /**
     * Creates a ZIP archive from a source directory using the system 'zip' command.
     * This approach matches the behavior of the previous ZipArchive-based version:
     * - The resulting ZIP contains the folder's contents at the root level (no top-level folder name).
     * - All files (including hidden/dot files) and subdirectories are included recursively.
     * - Empty directories are preserved.
     * - Existing destination file is removed to ensure a clean, fresh archive.
     *
     * Requirements:
     * - The system 'zip' utility must be installed and available in the PATH.
     * - PHP must allow shell execution (exec() not disabled in disable_functions).
     * - The process user must have read access to the source directory and write access to the destination.
     *
     * @param string $source Full path to the source directory (must exist).
     * @param string $destination Full path to the output ZIP file.
     * @throws Exception Throws exception on error
     */
    protected function createZipUsingSystemCommand(string $source, string $destination): void
    {
        // Check if the system zip command is available
        exec('zip --version 2>&1', $output, $returnVar);
        if ($returnVar !== 0) {
            throw new Exception('System "zip" command is not available or not executable.');
        }

        // Normalize and validate source path
        $source = rtrim(realpath($source), DIRECTORY_SEPARATOR);
        if (!$source || !is_dir($source)) {
            throw new Exception("Source directory does not exist or is invalid: $source");
        }

        // Ensure destination directory exists
        $destDir = dirname($destination);
        if (!is_dir($destDir) && !mkdir($destDir, 0755, true)) {
            throw new Exception("Cannot create destination directory: $destDir");
        }

        // Build safe shell command:
        // - Remove existing ZIP (if any) to ensure a clean archive
        // - Use subshell to cd into source and zip '.' (current directory contents)
        $command = 'rm -f ' . escapeshellarg($destination) .
            ' && (cd ' . escapeshellarg($source) .
            ' && zip -r ' . escapeshellarg($destination) . ' .)';

        // Execute and capture output/return code
        exec($command . ' 2>&1', $output, $returnVar);

        if ($returnVar !== 0) {
            throw new Exception('zip command failed: ' . implode(PHP_EOL, $output));
        }

        // Verify the archive was created
        if (!file_exists($destination)) {
            throw new Exception('ZIP file was not created despite command success.');
        }
    }


}

abstract class CSVProductExporter extends ProductExporter
{
    protected string $FILENAME = "catalog_products.csv";

    protected array $keys = array();
    protected array $values = array();
    protected string $SEPARATOR = ",";
    protected string $ENCLOSURE = '"';
    protected string $ESCAPE = "\\";
    protected string $EOL = PHP_EOL;
    protected mixed $fp = null;

    public function __construct()
    {
        parent::__construct();
        $this->keys = array();
        $this->values = array();
        $this->createKeys();
    }

    protected function defaultSelect() : SQLSelect
    {
        $bean = new SellableProducts();

        $query = $bean->query("prodID");
        $query->stmt->group_by = " prodID ";

        if (isset($_GET["filter_catID"])) {
            $catID = (int)$_GET["filter_catID"];
            $query->stmt->where()->match("catID", $catID);
        }
        return $query->stmt;
    }
    public function process() : void
    {

        $select = null;

        if (Session::Contains("ProductListSelect")) {
            $select = Session::get("ProductListSelect");
            @$select = unserialize($select);
        }

        if (!($select instanceof SQLSelect)) {
            Debug::ErrorLog("Using default ProductListSelect");
            $select = $this->defaultSelect();
        }
        else {
            Debug::ErrorLog("Using Deserialized ProductListSelect");
        }

        //the product ids of the list - the admin list query joins other tables, so its prodID (and the columns of
        //the order) are read from it as a derived table
        $select = $select->getAsDerived("export_list");
        $select->columns("export_list.prodID");


        $query = new SelectQuery($select);

        $this->processQuery($query);

        $query->exec();

        $this->writeHeader();
        while ($result = $query->nextResult()) {
            try {
                $this->writeItem(SellableItem::Load($result->get("prodID")));
            }
            catch (Exception $e) {
                //
            }
        }
    }

    protected function processQuery(SelectQuery $query) : void
    {
        $query->stmt->order("update_date", OrderDirection::DESC);
    }

    public function getToolTipText() : string
    {
        $names = array("facebook" => "Facebook", "google" => "Google", "google_merchant" => "Google Merchant");
        return tr("Download the products CSV for %s", $names[$this->typeName] ?? $this->typeName);
    }

    public function __destruct()
    {
        if ($this->fp) {
            fclose($this->fp);
        }
    }

    /**
     * Cleanup the value associative array and prepare
     * @return void
     */
    protected function resetValues() : void
    {
        $this->values = array();
        foreach ($this->keys as $idx => $keyName) {
            $this->values[$keyName] = "";
        }
    }

    public function writeHeader() : void
    {
        $outputFilename = $this->typeName . "_" . $this->FILENAME;
        header("Content-Type: text/csv");
        header("Content-Disposition: attachment;filename=".$outputFilename);
        $this->fp = fopen("php://output", "w");
        fputcsv($this->fp, $this->keys, $this->SEPARATOR, $this->ENCLOSURE, $this->ESCAPE);
    }

    /**
     * Output using fputcsv the values array
     * @param SellableItem $item
     * @return void
     */
    public function writeItem(SellableItem $item) : void
    {
        $this->resetValues();
        $this->processItem($item);
        fputcsv($this->fp, $this->values, $this->SEPARATOR, $this->ENCLOSURE, $this->ESCAPE);
    }

    /**
     * Setup the $keys associative array
     * @return void
     */
    protected abstract function createKeys() : void;

    /**
     * Fill values using data from SellableItem
     * @param SellableItem $item
     * @return void
     */
    protected abstract function processItem(SellableItem $item) : void;

}

class FacebookCSVExporter extends CSVProductExporter
{
    public function __construct()
    {
        parent::__construct();
        $this->typeName = "facebook";
    }

    protected function createKeys(): void
    {
        $this->keys = array("id", "content_id", "title", "description", "availability", "condition", "link", "image_link", "brand", "product_type", "price");

    }

    protected function processItem(SellableItem $item): void
    {
        $this->values["id"] = $item->getProductID();
        $this->values["content_id"] = $item->getProductID();
        $this->values["title"] = $item->getTitle();
        $this->values["description"] = mb_substr(Spark::PlainText($item->getDescription()), 0, 8000);
        $this->values["availability"] = "in stock";
        $this->values["condition"] = "new";

        $productURL = new ProductURL();
        $productURL->setProductID($item->getProductID());
        $this->values["link"] = $productURL->fullURL();

        $image_link = "";
        if ($item->getMainPhoto() instanceof StorageItem) {
            $image_link = $item->getMainPhoto()->hrefImage(StoreImageSize::Large->value);
            $image_link = new URL($image_link);
        }
        $this->values["image_link"] = $image_link->fullURL();

        $this->values["brand"] = $item->getBrandName();
        $this->values["product_type"] = $item->getCategoryName();

        $this->values["price"] = $item->getPriceInfo()->getSellPrice();
    }
}

class GoogleCSVExporter extends CSVProductExporter
{
    public function __construct()
    {
        parent::__construct();
        $this->typeName = "google";
    }

    protected function createKeys(): void
    {
        $this->keys = array(
            "handleId",
            "fieldType",
            "name",
            "description",
            "productImageUrl",
            "collection",
            "sku",
            "ribbon",
            "price",
            "surcharge",
            "visible",
            "discountMode",
            "discountValue",
            "inventory",
            "weight",
            "productOptionName",
            "productOptionType",
            "productOptionDescription",
            "additionalInfoTitle",
            "Additional info description",
            "customTextField",
            "customTextCharLimit",
            "customTextMandatory"
        );
    }

    protected function processItem(SellableItem $item): void
    {

        $this->values["handleId"] = $item->getProductID();
        $this->values["fieldType"] = "Product";
        $this->values["name"] = $item->getTitle();
        $this->values["description"] = mb_substr(Spark::PlainText($item->getDescription()), 0, 8000);

        $image_link = "";
        if ($item->getMainPhoto() instanceof StorageItem) {
            $image_link = $item->getMainPhoto()->hrefImage(StoreImageSize::Large->value)->fullURL();
        }
        $this->values["productImageUrl"] = $image_link;

        $this->values["collection"] = $item->getCategoryName();
        $this->values["sku"] = $item->getProductID();
        $this->values["ribbon"] = "";
        if ($item->isPromotion()) {
            $this->values["ribbon"] = "Promo";
        }
        $this->values["price"] = $item->getPriceInfo()->getSellPrice();
        $this->values["surcharge"] = "";
        $this->values["visible"] = "TRUE";
        $this->values["discountMode"] = "AMOUNT";
        $this->values["discountValue"] = $item->getPriceInfo()->getDiscountAmount();
        $this->values["inventory"] = "InStock";
        $this->values["weight"] = "0.000";
    }
}

class GoogleMerchantCSVExporter extends CSVProductExporter
{

    public function __construct()
    {
        parent::__construct();
        $this->typeName = "google_merchant";
        $this->SEPARATOR = "\t";
    }

    protected function createKeys(): void
    {

        $this->keys = array(
            "id",
            "title",
            "description",
            "condition",
            "link",
            "image_link",
            "availability",
            "price"
        );
    }

    protected function processItem(SellableItem $item): void
    {
        $this->values["id"] = $item->getProductID();
        $this->values["title"] = $item->getTitle();
        $this->values["description"] = mb_substr(Spark::PlainText($item->getDescription()), 0, 5000);
        $this->values["condition"] = "new";

        $productURL = new ProductURL();
        $productURL->setProductID($item->getProductID());
        $this->values["link"] = $productURL->fullURL();

        $image_link = "";
        if ($item->getMainPhoto() instanceof StorageItem) {
            $image_link = $item->getMainPhoto()->hrefImage(StoreImageSize::Large->value)->fullURL();
        }
        $this->values["image_link"] = $image_link;

        $this->values["availability"] = "in_stock";
        $this->values["price"] = formatPrice($item->getPriceInfo()->getSellPrice());

    }
}

class FullCSVExporter extends CSVProductExporter
{

    public function __construct()
    {
        parent::__construct();
        $this->typeName = "full";
    }

    public function getToolTipText(): string
    {
        return tr("Download all product data (CSV)");
    }

    protected function createKeys(): void
    {
        $this->keys = array("id", "category", "name", "seo_description", "description", "price", "old_price", "images");
    }

    protected function processItem(SellableItem $item): void
    {
        $this->values["id"] = $item->getProductID();
        $this->values["category"] = $item->getCategoryName();
        $this->values["name"] = $item->getTitle();
        $this->values["seo_description"] = $item->getSeoDescription();
        $this->values["description"] = $item->getDescription();

        $imageID = array();
        foreach($item->galleryItems() as $idx=>$storageItem){
            if ($storageItem instanceof StorageItem) {
                $imageID[] = $storageItem->id;
            }
        }
        $this->values["images"] = implode("|", $imageID);

        $this->values["price"] = $item->getPriceInfo()->getSellPrice();
        $this->values["old_price"] = $item->getPriceInfo()->getOldPrice();
    }
}

class UpdateCSVExporter extends CSVProductExporter
{
    public function __construct()
    {
        parent::__construct();
        $this->typeName = "export_update";
    }

    public function getToolTipText(): string
    {
        return tr("Download the product data for editing (CSV)");
    }

    protected function createKeys(): void
    {
        $this->keys = array("prodID", "product_name", "product_description", "seo_description");
    }

    protected function processItem(SellableItem $item): void
    {
        $this->values["prodID"] = $item->getProductID();
        $this->values["product_name"] =  $item->getTitle();
        $this->values["product_description"] = $item->getDescription();
        $this->values["seo_description"] = $item->getSeoDescription();
    }

    protected function processQuery(SelectQuery $query): void
    {
        $query->stmt->order("prodID", OrderDirection::DESC);
    }
}

class DownloadCSVProducts extends RequestResponder
{

    protected array $supported_content = array();
    protected string $type = "";
    protected array $processors = array();

    public function __construct()
    {
        parent::__construct();

        $this->addProcessor(new FacebookCSVExporter());
        $this->addProcessor(new GoogleCSVExporter());
        $this->addProcessor(new GoogleMerchantCSVExporter());
        $this->addProcessor(new FullCSVExporter());
        $this->addProcessor(new ImagesExporter());
        $this->addProcessor(new UpdateCSVExporter());
    }

    public function addProcessor(ProductExporter $processor) : void
    {
        $this->supported_content[] = $processor->getTypeName();
        $this->processors[$processor->getTypeName()] = $processor;
    }

    public function getProcessor(string $typeName) : CSVProductExporter
    {
        return $this->processors[$typeName];
    }

    public function getProcessorTypes() : array
    {
        return array_keys($this->processors);
    }

    public function createAction(string $title = ""): ?Action
    {
        if (!isset($this->processors[$title])) {
            throw new Exception("Unknown processor type $title");
        }
        $type = $title;
        $processor = $this->processors[$type];
        $tooltip = $processor->getToolTipText();

        $action = parent::createAction($title);
        $action->getURL()->add(new URLParameter("type", $type));
        $action->setTooltip($tooltip);

        return $action;
    }

    protected function processImpl() : void
    {

        //clear rendered state of startRender from SparkPage
        ob_end_clean();

        $processor = null;

        if (array_key_exists($this->type, $this->processors)) {
            $processor = $this->processors[$this->type];
        }

        if (!($processor instanceof ProductExporter)) throw new Exception("Export processor was not created");

        $processor->process();

        exit;

    }


    /**
     * @return void
     * @throws Exception
     */
    protected function parseParams() : void
    {
        if (!$this->url->contains("type")) {
            throw new Exception("Target type not specified");
        }

        $type = $this->url->get("type")->value();

        if (!in_array($type, $this->supported_content)) throw new Exception("Type not supported");

        $this->type = $type;

    }

    public function getParameterNames() : array
    {
        $result = parent::getParameterNames();
        $result[] = "type";
        return $result;
    }
}