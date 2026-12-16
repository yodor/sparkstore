<?php
include_once("utils/bulk/BulkAction.php");
include_once("store/utils/export/ProductEditCSV.php");
include_once("store/beans/ProductPhotosBean.php");
include_once("storage/ImageStorageObject.php");
include_once("storage/SparkFile.php");
include_once("storage/SparkHTTPResponse.php");

/**
 * The downloads of the products list (the selection bar, and the Export / Import menu for the whole filtered list):
 * the answer is the file - the page stays, the selection too
 */
abstract class ProductDownloadAction extends BulkAction
{
    public function __construct(string $name, string $label)
    {
        parent::__construct($name, $label);
        $this->keepSelection = true;
    }

    /**
     * Nothing of the page before the file (its buffers)
     */
    protected function cleanOutput() : void
    {
        while (ob_get_level() > 0) ob_end_clean();
    }
}

/**
 * The product data for editing - ProductEditCSV (';', UTF-8 with BOM); back with 'Import changes'
 */
class ExportEditCSVAction extends ProductDownloadAction
{
    public function __construct()
    {
        parent::__construct("export_edit", tr("Export for editing (CSV)"));
    }

    public function process(array $ids, DBTableBean $bean) : string
    {
        $this->cleanOutput();
        $filename = "products-edit-" . date("Y-m-d") . ".csv";
        header("Content-Type: text/csv; charset=utf-8");
        header("Content-Disposition: attachment; filename=\"$filename\"");
        header("Cache-Control: private, no-store");
        $stream = fopen("php://output", "w");
        ProductEditCSV::Write($ids, $stream);
        fclose($stream);
        exit;
    }
}

/**
 * The catalog in one archive: products.csv (the data with the category path and the file names of the photos) and
 * images/ (the photos as stored, <prodID>-<position>.<ext>). Built in a folder of the cache with ZipArchive (the
 * zip extension of PHP), the photos one at a time - the memory stays low; the folder and the archive removed after.
 */
class CatalogArchiveAction extends ProductDownloadAction
{
    const array COLUMNS = array("prodID", "category", "product_name", "brand_name", "price", "promo_price",
                                "stock_amount", "visible", "seo_title", "seo_description", "product_description", "photos");

    public function __construct()
    {
        parent::__construct("export_archive", tr("Catalog archive (ZIP)"));
    }

    public function process(array $ids, DBTableBean $bean) : string
    {
        if (!class_exists("ZipArchive")) throw new Exception(tr("The zip extension of PHP is not enabled"));
        @set_time_limit(0);

        $name = "catalog-" . date("Y-m-d-His") . "-" . Spark::RandomToken(4);
        $folder = Spark::Get(Config::CACHE_PATH) . "/" . $name;
        if (!mkdir($folder . "/images", 0700, true)) throw new Exception("Can not create the export folder");
        $zipFile = $folder . ".zip";

        try {
            $photos = $this->writePhotos($ids, $folder . "/images");
            $this->writeCSV($ids, $photos, $folder . "/products.csv");

            $zip = new ZipArchive();
            if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new Exception("Can not create the archive");
            }
            $zip->addFile($folder . "/products.csv", "products.csv");
            foreach ($photos as $files) {
                foreach ($files as $file) {
                    $zip->addFile($folder . "/images/" . $file, "images/" . $file);
                    //stored as they are - the photos are compressed already
                    $zip->setCompressionName("images/" . $file, ZipArchive::CM_STORE);
                }
            }
            if (!$zip->close()) throw new Exception("Can not write the archive");
        }
        finally {
            Spark::DeleteFolder($folder);
        }

        $this->cleanOutput();
        $file = new SparkFile();
        $file->setPath(Spark::Get(Config::CACHE_PATH));
        $file->setFilename(basename($zipFile));
        register_shutdown_function(function () use ($zipFile) {
            @unlink($zipFile);
        });
        ignore_user_abort(true);
        $response = new SparkHTTPResponse();
        $response->setCacheControl("private, no-store");
        $response->sendFile($file);
        exit;
    }

    /**
     * The photos of the products into '$folder' - the file names by product
     * @return array prodID => array of file names
     * @throws Exception
     */
    protected function writePhotos(array $ids, string $folder) : array
    {
        $photos = array();
        $bean = new ProductPhotosBean();
        foreach (array_chunk(array_map("intval", $ids), 500) as $part) {
            //the keys first - then each photo alone (a photo is a blob)
            $query = $bean->query($bean->key(), "prodID", "position");
            $query->stmt->where()->expression("prodID IN (" . implode(",", $part) . ")");
            $query->stmt->order("prodID", OrderDirection::ASC);
            $query->stmt->order("position", OrderDirection::ASC);
            $query->exec();
            $list = array();
            while ($row = $query->next()) $list[] = $row;
            $query->free();

            foreach ($list as $row) {
                $data = $bean->getValue((int)$row[$bean->key()], "photo");
                $photo = @unserialize((string)$data);
                if (!($photo instanceof StorageObject)) continue;
                $extension = match ($photo->buffer()->mime()) {
                    "image/jpeg" => "jpg", "image/png" => "png", "image/gif" => "gif", "image/avif" => "avif",
                    default => "webp",
                };
                $prodID = (int)$row["prodID"];
                $filename = $prodID . "-" . (count($photos[$prodID] ?? array()) + 1) . "." . $extension;
                file_put_contents($folder . "/" . $filename, $photo->data());
                $photos[$prodID][] = $filename;
                $photo = null;
            }
        }
        return $photos;
    }

    /**
     * products.csv - as the edit file (';', UTF-8 with BOM), with the category path and the photos
     * @throws Exception
     */
    protected function writeCSV(array $ids, array $photos, string $file) : void
    {
        $stream = fopen($file, "w");
        fwrite($stream, ProductEditCSV::BOM);
        fputcsv($stream, CatalogArchiveAction::COLUMNS, ProductEditCSV::SEPARATOR, ProductEditCSV::ENCLOSURE, ProductEditCSV::ESCAPE);

        $bean = new ProductsBean();
        foreach (array_chunk(array_map("intval", $ids), 500) as $part) {
            $query = $bean->query();
            $query->stmt->columns("p.prodID", "p.product_name", "p.brand_name", "p.price", "p.promo_price", "p.stock_amount",
                                  "p.visible", "p.seo_title", "p.seo_description", "p.product_description");
            $query->stmt->alias("(SELECT GROUP_CONCAT(parent.category_name ORDER BY parent.lft SEPARATOR ' > ')
                FROM product_categories node JOIN product_categories parent ON node.lft BETWEEN parent.lft AND parent.rgt
                WHERE node.catID = p.catID)", "category");
            $query->stmt->from(" products p ");
            $query->stmt->where()->expression("p.prodID IN (" . implode(",", $part) . ")");
            $query->exec();
            $rows = array();
            while ($row = $query->next()) $rows[(int)$row["prodID"]] = $row;
            $query->free();

            foreach ($part as $id) {
                if (!isset($rows[$id])) continue;
                $row = $rows[$id];
                $row["photos"] = implode(",", $photos[$id] ?? array());
                $values = array();
                foreach (CatalogArchiveAction::COLUMNS as $name) $values[] = (string)($row[$name] ?? "");
                fputcsv($stream, $values, ProductEditCSV::SEPARATOR, ProductEditCSV::ENCLOSURE, ProductEditCSV::ESCAPE);
            }
        }
        fclose($stream);
    }
}
