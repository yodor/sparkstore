<?php
include_once("store/beans/ProductsBean.php");
include_once("iterators/SelectQuery.php");

/**
 * The product data for editing outside (Excel, LibreOffice) and back: one CSV for the export and the import.
 * UTF-8 with a BOM, ';' between the values (Excel of a Bulgarian Windows reads it as columns), a header line of the
 * column names. The import takes any of the columns after prodID - a column left out of the file is not touched -
 * and compares each row with the product: only the changes are written, after the preview (ImportUpdateFormResponder).
 */
class ProductEditCSV
{
    const string SEPARATOR = ";";
    const string ENCLOSURE = '"';
    const string ESCAPE = "";
    const string BOM = "\xEF\xBB\xBF";

    /**
     * The columns of the file - the product columns, in this order
     */
    const array COLUMNS = array("prodID", "product_name", "price", "promo_price", "stock_amount", "visible",
                                "seo_title", "seo_description", "product_description");

    /**
     * Write the products '$ids' (in this order) to '$stream'
     * @param array $ids int
     * @param resource $stream
     * @throws Exception
     */
    public static function Write(array $ids, $stream) : void
    {
        fwrite($stream, ProductEditCSV::BOM);
        fputcsv($stream, ProductEditCSV::COLUMNS, ProductEditCSV::SEPARATOR, ProductEditCSV::ENCLOSURE, ProductEditCSV::ESCAPE);
        foreach (ProductEditCSV::Rows($ids) as $row) {
            $values = array();
            foreach (ProductEditCSV::COLUMNS as $name) $values[] = (string)($row[$name] ?? "");
            fputcsv($stream, $values, ProductEditCSV::SEPARATOR, ProductEditCSV::ENCLOSURE, ProductEditCSV::ESCAPE);
        }
    }

    /**
     * The product rows of '$ids' (the file's columns) by id, in the order of '$ids' - read in parts
     * @param array $ids int
     * @return Generator array by column name
     * @throws Exception
     */
    public static function Rows(array $ids) : Generator
    {
        $bean = new ProductsBean();
        foreach (array_chunk(array_map("intval", $ids), 500) as $part) {
            $query = $bean->query(...ProductEditCSV::COLUMNS);
            $query->stmt->where()->expression($bean->key() . " IN (" . implode(",", $part) . ")");
            $query->exec();
            $rows = array();
            while ($result = $query->next()) {
                $rows[(int)$result[$bean->key()]] = $result;
            }
            $query->free();
            foreach ($part as $id) {
                if (isset($rows[$id])) yield $rows[$id];
            }
        }
    }

    /**
     * Read an edit file '$data' and compare it with the products: the changes to write, the rows that can not be
     * written (their line and the reason), the count of the rows without a change
     * @param string $data the file
     * @return array{changes: array, errors: array, unchanged: int, columns: array}
     *   changes: prodID => array(column => array(old, new)) plus "product_name" for the preview
     * @throws Exception the file is not an edit file (its header)
     */
    public static function Compare(string $data) : array
    {
        if (str_starts_with($data, ProductEditCSV::BOM)) $data = substr($data, strlen(ProductEditCSV::BOM));
        $stream = fopen("php://memory", "r+");
        fwrite($stream, $data);
        rewind($stream);

        try {
            $header = fgetcsv($stream, 0, ProductEditCSV::SEPARATOR, ProductEditCSV::ENCLOSURE, ProductEditCSV::ESCAPE);
            if (!is_array($header) || count($header) < 2) {
                throw new Exception(tr("Incorrect CSV format of the file") . " - " . tr("the columns are separated by ';'"));
            }
            $header = array_map(fn($name) => trim((string)$name), $header);
            foreach ($header as $name) {
                if (!in_array($name, ProductEditCSV::COLUMNS, true)) throw new Exception(tr("Unknown column name: %s", $name));
            }
            if ($header[0] !== "prodID") throw new Exception(tr("The first column must be '%s'", "prodID"));
            if (count(array_unique($header)) !== count($header)) throw new Exception(tr("Incorrect number of key columns"));

            //the lines of the file by product
            $lines = array();
            $errors = array();
            $lineNumber = 1;
            while (($line = fgetcsv($stream, 0, ProductEditCSV::SEPARATOR, ProductEditCSV::ENCLOSURE, ProductEditCSV::ESCAPE)) !== false) {
                $lineNumber++;
                if ($line === array(null) || (count($line) === 1 && trim((string)$line[0]) === "")) continue;
                if (count($line) !== count($header)) {
                    $errors[] = array("line" => $lineNumber, "error" => tr("Incorrect number of columns - %s expected", count($header)));
                    continue;
                }
                $values = array_combine($header, $line);
                $id = (int)$values["prodID"];
                if ($id < 1) {
                    $errors[] = array("line" => $lineNumber, "error" => tr("Incorrect product ID"));
                    continue;
                }
                $lines[$id] = array("line" => $lineNumber, "values" => $values);
            }
        }
        finally {
            fclose($stream);
        }

        $changes = array();
        $unchanged = 0;
        $found = array();
        foreach (ProductEditCSV::Rows(array_keys($lines)) as $row) {
            $id = (int)$row["prodID"];
            $found[$id] = true;
            $line = $lines[$id];
            try {
                $new = ProductEditCSV::Values($line["values"], $row);
            }
            catch (Exception $e) {
                $errors[] = array("line" => $line["line"], "error" => $e->getMessage());
                continue;
            }
            $diff = array();
            foreach ($new as $name => $value) {
                if (ProductEditCSV::Same($name, (string)($row[$name] ?? ""), $value)) continue;
                $diff[$name] = array((string)($row[$name] ?? ""), $value);
            }
            if (count($diff) < 1) {
                $unchanged++;
                continue;
            }
            $changes[$id] = array("product_name" => (string)$row["product_name"], "line" => $line["line"], "columns" => $diff);
        }
        foreach ($lines as $id => $line) {
            if (!isset($found[$id])) $errors[] = array("line" => $line["line"], "error" => tr("No product with ID %s", $id));
        }
        usort($errors, fn($a, $b) => $a["line"] <=> $b["line"]);

        return array("changes" => $changes, "errors" => $errors, "unchanged" => $unchanged, "columns" => array_slice($header, 1));
    }

    /**
     * The values of a line, checked and cleaned as the product editor does (the columns of the file only)
     * @param array $values column => text of the file
     * @param array $row the product now
     * @return array column => value
     * @throws Exception the reason a value can not be written
     */
    protected static function Values(array $values, array $row) : array
    {
        $result = array();
        foreach ($values as $name => $text) {
            if ($name === "prodID") continue;
            $text = trim((string)$text);
            switch ($name) {
                case "product_name":
                    $text = Spark::SanitizeInput($text);
                    if ($text === "") throw new Exception(tr("The product name is empty"));
                    $result[$name] = $text;
                    break;
                case "price":
                case "promo_price":
                    $result[$name] = ProductEditCSV::Price($text);
                    break;
                case "stock_amount":
                    if (!preg_match("/^\d+$/", $text)) throw new Exception(tr("Incorrect stock amount: %s", $text));
                    $result[$name] = (string)(int)$text;
                    break;
                case "visible":
                    $flag = mb_strtolower($text);
                    if (in_array($flag, array("1", "yes", "да"), true)) $result[$name] = "1";
                    else if (in_array($flag, array("0", "no", "не", ""), true)) $result[$name] = "0";
                    else throw new Exception(tr("Incorrect value of '%s': %s", "visible", $text));
                    break;
                case "product_description":
                    //HTML - cleaned as the editor's input
                    $result[$name] = Spark::SanitizeInput($text, true);
                    break;
                default:
                    $result[$name] = Spark::SanitizeInput($text);
            }
        }
        //the promo price below the price (0 - no promotion), as the product editor asks
        $price = (float)($result["price"] ?? $row["price"] ?? 0);
        $promo = (float)($result["promo_price"] ?? $row["promo_price"] ?? 0);
        if ($promo > 0 && $promo >= $price) throw new Exception(tr("The promo price must be lower than the sell price"));
        return $result;
    }

    /**
     * A price of the file: '12.50' or '12,50' (Excel of a Bulgarian Windows), no thousands separators
     * @throws Exception
     */
    protected static function Price(string $text) : string
    {
        $value = str_replace(array(",", " "), array(".", ""), $text);
        if ($value === "") $value = "0";
        if (!preg_match("/^\d+(\.\d{1,2})?$/", $value)) throw new Exception(tr("Incorrect price: %s", $text));
        return number_format((float)$value, 2, ".", "");
    }

    /**
     * The value of the file equals the one of the product - the numbers by value, the texts as they are
     */
    protected static function Same(string $name, string $old, string $new) : bool
    {
        if (in_array($name, array("price", "promo_price"), true)) return abs((float)$old - (float)$new) < 0.001;
        if (in_array($name, array("stock_amount", "visible"), true)) return (int)$old === (int)$new;
        return str_replace("\r\n", "\n", $old) === str_replace("\r\n", "\n", $new);
    }
}
