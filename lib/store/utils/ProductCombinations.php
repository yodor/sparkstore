<?php
include_once("store/beans/ProductCombinationsBean.php");
include_once("store/beans/ProductVariantsBean.php");
include_once("store/beans/ProductsBean.php");
include_once("db/DBQuery.php");
include_once("sql/SQLUpdate.php");
include_once("sql/SQLDelete.php");

/**
 * The stock per combination of the values of a product (variants step B): the combinations of the options the
 * administrator chose (Размер and Цвят, not the gift wrapping) - each with its stock and code. A product with
 * combinations: its stock is their sum, the product page shows the combinations not in stock, the cart takes only a
 * combination in stock, an order takes the pieces off the combination.
 *
 * A combination: array("pcmID" => int, "key" => "12-37", "values" => array(option name => value),
 *                      "label" => "Размер: M, Цвят: Черен", "stock" => int, "sku" => string)
 */
class ProductCombinations
{
    /**
     * The values the product is sold in: option name => array(voID => value), in the order of the product page
     * @return array<string, array<int, string>>
     */
    public static function Options(int $prodID) : array
    {
        $options = array();
        $bean = new ProductVariantsBean();
        $query = $bean->queryProduct($prodID);
        $query->exec();
        while ($row = $query->nextResult()) {
            $options[(string)$row->get("option_name")][(int)$row->get("voID")] = (string)$row->get("option_value");
        }
        $query->free();
        return $options;
    }

    /**
     * The combinations of the product - those of values it is no longer sold in are left out
     * @return array<int, array> pcmID => combination
     */
    public static function Load(int $prodID, ?array $options = null) : array
    {
        //the rows first - a product without combinations costs one small query
        $rows = array();
        $bean = new ProductCombinationsBean();
        $query = $bean->query("pcmID", "combination", "stock_amount", "sku");
        $query->stmt->where()->match("prodID", $prodID);
        $query->stmt->order("pcmID", OrderDirection::ASC);
        $query->exec();
        while ($row = $query->nextResult()) $rows[] = $row->toArray();
        $query->free();
        if (count($rows) < 1) return array();

        $options = $options ?? ProductCombinations::Options($prodID);
        $values = array();
        foreach ($options as $name => $list) {
            foreach ($list as $voID => $value) $values[$voID] = array($name, $value);
        }

        $result = array();
        foreach ($rows as $row) {
            $combination = array();
            $stale = false;
            foreach (explode("-", (string)$row["combination"]) as $voID) {
                if (!isset($values[(int)$voID])) {
                    $stale = true;
                    break;
                }
                [$name, $value] = $values[(int)$voID];
                $combination[$name] = $value;
            }
            if ($stale || count($combination) < 1) continue;
            //in the order of the options of the product page
            $ordered = array();
            foreach (array_keys($options) as $name) {
                if (isset($combination[$name])) $ordered[$name] = $combination[$name];
            }
            $pcmID = (int)$row["pcmID"];
            $result[$pcmID] = array(
                "pcmID" => $pcmID,
                "key" => (string)$row["combination"],
                "values" => $ordered,
                "label" => implode(", ", array_map(fn($name, $value) => "$name: $value", array_keys($ordered), $ordered)),
                "stock" => (int)$row["stock_amount"],
                "sku" => (string)($row["sku"] ?? ""),
            );
        }
        return $result;
    }

    /**
     * The options the combinations of the product are made of - none without combinations
     * @return string[]
     */
    public static function OptionNames(array $combinations) : array
    {
        $first = reset($combinations);
        return is_array($first) ? array_keys($first["values"]) : array();
    }

    /**
     * The combination of the chosen values ('$selected' option name => value) - null when none matches
     */
    public static function Find(array $combinations, array $selected) : ?array
    {
        foreach ($combinations as $combination) {
            $match = true;
            foreach ($combination["values"] as $name => $value) {
                if (($selected[$name] ?? null) !== $value) {
                    $match = false;
                    break;
                }
            }
            if ($match) return $combination;
        }
        return null;
    }

    /**
     * The combinations of all the values of the options '$names': the missing ones added (no stock), those of other
     * options or values removed, the stock of the others kept; the product stock their sum
     * @param string[] $names
     * @return int the number of the combinations
     */
    public static function Generate(int $prodID, array $names) : int
    {
        $options = ProductCombinations::Options($prodID);
        $keys = array(array());
        foreach ($options as $name => $values) {
            if (!in_array($name, $names, true) || count($values) < 1) continue;
            $next = array();
            foreach ($keys as $key) {
                foreach (array_keys($values) as $voID) $next[] = array_merge($key, array($voID));
            }
            $keys = $next;
        }
        $keys = array_filter($keys, fn(array $key) => count($key) > 0);
        $keys = array_map(function (array $key) : string {
            sort($key, SORT_NUMERIC);
            return implode("-", $key);
        }, $keys);

        $bean = new ProductCombinationsBean();
        $existing = array();
        $query = $bean->query("pcmID", "combination");
        $query->stmt->where()->match("prodID", $prodID);
        $query->exec();
        while ($row = $query->nextResult()) $existing[(string)$row->get("combination")] = (int)$row->get("pcmID");
        $query->free();

        foreach ($existing as $key => $pcmID) {
            if (!in_array($key, $keys, true)) $bean->delete($pcmID);
        }
        foreach ($keys as $key) {
            if (!isset($existing[$key])) $bean->insert(array("prodID" => $prodID, "combination" => $key, "stock_amount" => 0));
        }
        ProductCombinations::SyncStock($prodID);
        return count($keys);
    }

    /**
     * All the combinations of the product removed - its stock is its own again (kept as it is)
     */
    public static function Clear(int $prodID) : void
    {
        $delete = SQLDelete::Table("product_combinations");
        $delete->where()->match("prodID", $prodID);
        $query = new DBQuery();
        $query->exec($delete);
    }

    /**
     * The stock and the code of the combinations of the product: pcmID => array("stock" => , "sku" => )
     */
    public static function Save(int $prodID, array $rows) : void
    {
        $bean = new ProductCombinationsBean();
        foreach ($rows as $pcmID => $data) {
            $row = $bean->getByID((int)$pcmID, "prodID");
            if ((int)($row["prodID"] ?? 0) !== $prodID) continue;
            $sku = trim((string)($data["sku"] ?? ""));
            $bean->update((int)$pcmID, array(
                "stock_amount" => max(0, (int)($data["stock"] ?? 0)),
                "sku" => ($sku !== "") ? mb_substr($sku, 0, 64) : null,
            ));
        }
        ProductCombinations::SyncStock($prodID);
    }

    /**
     * The pieces of an order taken off the combination (not below zero)
     */
    public static function Decrement(int $pcmID, int $amount) : void
    {
        $update = SQLUpdate::Table("product_combinations pcm");
        $update->column("pcm.stock_amount")->set("GREATEST(pcm.stock_amount - :amount, 0)")->bind(":amount", $amount);
        $update->where()->match("pcm.pcmID", $pcmID);
        $query = new DBQuery();
        $query->exec($update);
    }

    /**
     * True if the product has combinations (its stock is theirs)
     */
    public static function Has(int $prodID) : bool
    {
        $bean = new ProductCombinationsBean();
        $query = $bean->query("pcmID");
        $query->stmt->where()->match("prodID", $prodID);
        $query->stmt->limit(1);
        $query->exec();
        $found = (bool)$query->nextResult();
        $query->free();
        return $found;
    }

    /**
     * The stock of the product set to the sum of its combinations - nothing without combinations
     * @return array{0:int, 1:int}|null the stock before and after, null without combinations
     */
    public static function SyncStock(int $prodID) : ?array
    {
        $combinations = ProductCombinations::Load($prodID);
        if (count($combinations) < 1) return null;
        $sum = array_sum(array_map(fn(array $combination) => $combination["stock"], $combinations));
        $products = new ProductsBean();
        $old = (int)($products->getByID($prodID, "stock_amount")["stock_amount"] ?? 0);
        if ($old !== $sum) {
            $update = SQLUpdate::Table("products p");
            $update->column("p.stock_amount")->set(":stock")->bind(":stock", $sum);
            $update->where()->match("p.prodID", $prodID);
            $query = new DBQuery();
            $query->exec($update);
        }
        return array($old, $sum);
    }
}
