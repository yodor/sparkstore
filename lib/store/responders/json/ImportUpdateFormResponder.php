<?php
include_once("responders/json/JSONFormResponder.php");
include_once("store/forms/ImportUpdateChooserForm.php");
include_once("store/beans/ProductsBean.php");
include_once("store/utils/export/ProductEditCSV.php");
include_once("dbdriver/DBManager.php");
include_once("utils/Session.php");

/**
 * 'Import changes' of the products list - the edit file (ProductEditCSV) back, in two steps of one dialog:
 *  1. the file: compared with the products - the dialog shows the changes (old -> new), the lines that can not be
 *     written and why; nothing is written yet. The changes wait in a file of the cache, its token in the session.
 *  2. OK: the changes of the preview written (one transaction) - the result as the message.
 */
class ImportUpdateFormResponder extends JSONFormResponder
{
    const string KEY_APPLY = "apply_token";
    const string SESSION_KEY = "ImportUpdatePlan";

    /**
     * Early processing - everything is read from the request
     */
    public static function EarlyProcessing() : bool
    {
        return true;
    }

    protected function createForm(): InputForm
    {
        return new ImportUpdateChooserForm();
    }

    public function _submit(JSONResponse $resp): void
    {
        //the second step: the changes of the preview
        if (isset($_POST[ImportUpdateFormResponder::KEY_APPLY])) {
            $this->apply($resp, (string)$_POST[ImportUpdateFormResponder::KEY_APPLY]);
            return;
        }
        parent::_submit($resp);
    }

    protected static function PlanFile(string $token) : string
    {
        if (!preg_match("/^[A-Za-z0-9_-]+$/", $token)) throw new Exception(tr("The import has expired - choose the file again"));
        return Spark::Get(Config::CACHE_PATH) . "/import-plan-" . $token . ".json";
    }

    protected function onProcessSuccess(JSONResponse $resp): void
    {
        $uploadFiles = $this->form->getInput("update_file")->getValue();
        $file = $uploadFiles[0] ?? null;
        if (!($file instanceof FileStorageObject)) throw new Exception(tr("Incorrect upload file"));

        $result = ProductEditCSV::Compare($file->data());
        $changes = $result["changes"];

        if (count($changes) < 1) {
            $resp->message = tr("No changes to import") . " - " . tr("Unchanged: %s", $result["unchanged"])
                . (count($result["errors"]) > 0 ? ". " . tr("Lines that can not be imported: %s", count($result["errors"])) : "");
            return;
        }

        //the plan: the new values by product, until OK
        $token = Spark::RandomToken(24);
        $plan = array();
        foreach ($changes as $id => $change) {
            foreach ($change["columns"] as $name => $values) $plan[$id][$name] = $values[1];
        }
        $this->clearOldPlans();
        if (file_put_contents(ImportUpdateFormResponder::PlanFile($token), json_encode($plan, JSON_THROW_ON_ERROR)) === false) {
            throw new Exception("Can not keep the import");
        }
        Session::Set(ImportUpdateFormResponder::SESSION_KEY, $token);

        $resp->message = "";
        $this->renderPreview($token, $result);
    }

    /**
     * The plans of the imports left without OK - older than a day
     */
    protected function clearOldPlans() : void
    {
        foreach (glob(Spark::Get(Config::CACHE_PATH) . "/import-plan-*.json") ?: array() as $old) {
            if (filemtime($old) < time() - 86400) @unlink($old);
        }
    }

    /**
     * The changes in the dialog - a form of the dialog's name: its OK sends the token
     */
    protected function renderPreview(string $token, array $result) : void
    {
        $labels = array("product_name" => tr("Product Name"), "price" => tr("Price"), "promo_price" => tr("Promo Price"),
                        "stock_amount" => tr("Stock Amount"), "visible" => tr("Visible"), "seo_title" => tr("SEO Title"),
                        "seo_description" => tr("SEO Description"), "product_description" => tr("Description"));
        $text = fn(string $value) => htmlspecialchars($value, ENT_QUOTES);
        $short = fn(string $value) => mb_strlen($value) > 60 ? mb_substr($value, 0, 60) . "…" : $value;

        $name = Spark::AttributeValue($this->form->getName());
        echo "<form name='$name' class='ImportPreview' method='post'>";
        echo "<input type='hidden' name='" . ImportUpdateFormResponder::KEY_APPLY . "' value='" . Spark::AttributeValue($token) . "'>";
        echo "<p class='summary'><b>" . $text(tr("Products to update: %s", count($result["changes"]))) . "</b>";
        echo " · " . $text(tr("Unchanged: %s", $result["unchanged"]));
        if (count($result["errors"]) > 0) echo " · <span class='error'>" . $text(tr("Lines that can not be imported: %s", count($result["errors"]))) . "</span>";
        echo "</p>";

        echo "<div class='changes'><table><thead><tr><th>" . $text(tr("Line")) . "</th><th>ID</th><th>" . $text(tr("Product Name")) . "</th><th>" . $text(tr("Changes")) . "</th></tr></thead><tbody>";
        $shown = 0;
        foreach ($result["changes"] as $id => $change) {
            if (++$shown > 300) break;
            $items = array();
            foreach ($change["columns"] as $column => $values) {
                [$old, $new] = $values;
                $label = $text($labels[$column] ?? $column);
                if (in_array($column, array("product_description", "seo_description"), true)) {
                    $items[] = "<b>$label</b>: " . $text(tr("changed"));
                }
                else {
                    $items[] = "<b>$label</b>: <s>" . $text($short($old)) . "</s> → " . $text($short($new));
                }
            }
            echo "<tr><td>" . (int)$change["line"] . "</td><td>" . (int)$id . "</td><td>" . $text($change["product_name"]) . "</td><td>" . implode("<br>", $items) . "</td></tr>";
        }
        echo "</tbody></table>";
        if (count($result["changes"]) > 300) echo "<p>" . $text(tr("… and %s more", count($result["changes"]) - 300)) . "</p>";
        echo "</div>";

        if (count($result["errors"]) > 0) {
            echo "<div class='errors'><p><b>" . $text(tr("Not imported")) . "</b></p><ul>";
            foreach (array_slice($result["errors"], 0, 100) as $error) {
                echo "<li>" . $text(tr("Line %s", $error["line"])) . ": " . $text($error["error"]) . "</li>";
            }
            echo "</ul></div>";
        }
        //the button of the dialog (JSONFormDialog: Submit)
        echo "<p class='note'>" . $text(tr("'%s' writes these changes", tr("Submit"))) . "</p>";
        echo "</form>";
    }

    /**
     * The changes of the preview '$token' - only the one of this session, once
     */
    protected function apply(JSONResponse $resp, string $token) : void
    {
        if ($token === "" || !hash_equals((string)Session::Get(ImportUpdateFormResponder::SESSION_KEY, ""), $token)) {
            throw new Exception(tr("The import has expired - choose the file again"));
        }
        $file = ImportUpdateFormResponder::PlanFile($token);
        $plan = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
        if (!is_array($plan)) throw new Exception(tr("The import has expired - choose the file again"));

        $bean = new ProductsBean();
        $db = DBManager::Driver($bean->getDB()->getConfig()->getName());
        try {
            $db->transaction();
            foreach ($plan as $id => $values) {
                $bean->update((int)$id, $values, $db);
            }
            $db->commit();
        }
        catch (Exception $e) {
            $db->rollback();
            throw $e;
        }
        @unlink($file);
        Session::Remove(ImportUpdateFormResponder::SESSION_KEY);
        $resp->message = tr("Products updated: %s", count($plan));
    }
}
