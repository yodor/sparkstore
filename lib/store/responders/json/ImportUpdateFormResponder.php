<?php
include_once("responders/json/JSONFormResponder.php");
include_once("store/forms/ImportUpdateChooserForm.php");
include_once("store/beans/ProductsBean.php");


class ImportUpdateFormResponder extends JSONFormResponder
{

    /**
     * Early processing - everything is read from the request
     */
    public static function EarlyProcessing() : bool
    {
        return true;
    }


    public function __construct()
    {
        parent::__construct();
    }

    protected function createForm(): InputForm
    {
        return new ImportUpdateChooserForm();
    }

    protected function onProcessSuccess(JSONResponse $resp): void
    {
        parent::onProcessSuccess($resp);
        $uploadFiles = $this->form->getInput("update_file")->getValue();

        $file = $uploadFiles[0];
        if (!($file instanceof FileStorageObject)) {
            throw new Exception(tr("Incorrect upload file"));
        }

        $separator = ",";
        $enclosure = '"';
        $escape = "\\";

        //the file as it is (a data: address would URL-decode it - '%20' in a description became a space)
        $stream = fopen("php://memory", "r+");
        if (!$stream) throw new Exception(tr("The uploaded file can not be opened"));
        fwrite($stream, $file->data());
        rewind($stream);

        try {

            //skip BOM if any
            if (fread($stream, 3) !== "\xEF\xBB\xBF") {
                // if there is no BOM rewind
                rewind($stream);
            }
            else {
                Debug::ErrorLog("BOM UTF-8 skipped");
            }

            //read key column names
            $line = fgetcsv($stream, 0, $separator, $enclosure, $escape);

            if (!is_array($line)) {
                throw new Exception(tr("Incorrect CSV format of the file"));
            }

            $keyNames = array(0 => "prodID", 1 => "product_name", 2 => "product_description", 3 => "seo_description");

            $keyCount = count($keyNames);
            if (count($line) != $keyCount) {
                throw new Exception(tr("Incorrect number of key columns"));
            }

            for ($i = 0; $i < $keyCount; $i++) {
                if (strcmp($line[$i], $keyNames[$i]) !== 0) {
                    throw new Exception(tr("Unknown column name: %s", (string)$line[$i]));
                }
            }


            $bean = new ProductsBean();

            $db = DBManager::Driver();

            try {

                $db->transaction();

                $productsUpdated = 0;

                while (($line = fgetcsv($stream, 0, $separator, $enclosure, $escape)) !== FALSE) {

                    if (count($line) != $keyCount) throw new Exception(tr("Incorrect number of columns - %s expected", (int)$keyCount));

                    $prodID = (int)$line[0];
                    $productName = Spark::SanitizeInput($line[1]);
                    //the description is HTML (the export gives it with its paragraphs) - cleaned as the editor's input
                    $productDescription = Spark::SanitizeInput($line[2], true);
                    $seoDescription = Spark::SanitizeInput($line[3]);
                    $updateData = array("product_name" => $productName,
                        "product_description" => $productDescription,
                        "seo_description" => $seoDescription,
                    );

                    Debug::ErrorLog("Going to update prodID: $prodID ...");

                    $bean->update($prodID, $updateData, $db);
                    $productsUpdated++;
                }

                $db->commit();
                $resp->message = tr("Products updated: %s", (int)$productsUpdated);

                fclose($stream);

            } catch (Exception $e) {
                $db->rollback();
                throw $e;
            }
        }
        catch (Exception $e) {
            fclose($stream);
            throw $e;
        }

    }

}