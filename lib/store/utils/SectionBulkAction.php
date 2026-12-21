<?php
include_once("utils/bulk/BulkAction.php");
include_once("store/beans/SectionsBean.php");
include_once("store/beans/ProductSectionsBean.php");

/**
 * Products list > the selection bar: 'Add to section...' / 'Remove from section...' - the section chosen in a dialog
 * (BulkAction choices: the sections in their admin order), the selected products (or the whole filtered list) added to
 * it or taken out of it in one transaction. A product already in the section stays as it is.
 */
class SectionBulkAction extends BulkAction
{
    const string ADD = "section_add";
    const string REMOVE = "section_remove";

    public function __construct(string $name)
    {
        $add = ($name === SectionBulkAction::ADD);
        parent::__construct($name, $add ? tr("Add to section...") : tr("Remove from section..."));
        $this->setChoices(SectionBulkAction::Sections(), $add ? tr("Add the products to the section") : tr("Remove the products from the section"));
    }

    /**
     * secID => section title, in their admin order
     */
    public static function Sections() : array
    {
        $sections = new SectionsBean();
        $query = $sections->query("secID", "section_title");
        $query->stmt->order("position", OrderDirection::ASC);
        $query->exec();
        $result = array();
        while ($row = $query->nextResult()) {
            $result[(int)$row->get("secID")] = (string)$row->get("section_title");
        }
        $query->free();
        return $result;
    }

    public function process(array $ids, DBTableBean $bean) : string
    {
        $secID = (int)$this->choice;
        $title = $this->choices[$this->choice] ?? "";
        $ids = array_values(array_unique(array_map("intval", $ids)));
        if (count($ids) < 1) return "";

        $db = DBManager::Driver();
        try {
            $db->transaction();
            if ($this->name === SectionBulkAction::ADD) {
                //the products not yet in the section
                $select = SQLSelect::Table("product_sections");
                $select->columns("prodID");
                $select->where()->match("secID", $secID);
                $select->where()->expression("prodID IN (" . implode(",", $ids) . ")");
                $query = new SelectQuery($select, "prodID");
                $query->exec();
                $present = array();
                while ($row = $query->nextResult()) $present[(int)$row->get("prodID")] = true;
                $query->free();
                $missing = array_values(array_filter($ids, fn($prodID) => !isset($present[$prodID])));
                if (count($missing) > 0) {
                    $insert = SQLInsert::Table("product_sections");
                    $colProdID = $insert->columnArray("prodID");
                    $colSecID = $insert->columnArray("secID");
                    foreach ($missing as $prodID) {
                        $colProdID->addValue($prodID);
                        $colSecID->addValue($secID);
                    }
                    $db->query($insert)->free();
                }
                $message = tr("Added to '%s': %s", $title, count($missing));
            }
            else {
                $delete = SQLDelete::Table("product_sections");
                $delete->where()->match("secID", $secID);
                $delete->where()->expression("prodID IN (" . implode(",", $ids) . ")");
                $db->query($delete)->free();
                $message = tr("Removed from '%s'", $title);
            }
            $db->commit();
        }
        catch (Exception $e) {
            $db->rollback();
            throw $e;
        }
        return $message;
    }
}
