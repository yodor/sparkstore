<?php
include_once("utils/menu/MenuServiceLinks.php");
include_once("store/utils/CatalogParts.php");

/**
 * The menu items the store draws from its catalog (MenuServiceLinks - the 'Type' of a menu item in Content > Menu):
 * - category: the item opens the category; with 'sub' its sub categories are its sub menu
 * - categories: the item is replaced by the top categories; with 'sub' each with its sub categories
 * - sections / brands: the item keeps its title and opens all the products; its sub menu - the sections / brands
 */
class StoreMenuServices
{
    /**
     * The categories in tree order: catID => array("name", "parentID") - read once a request
     * @var array<int, array{name:string, parentID:int}>|null
     */
    protected static ?array $categories = null;

    public static function Register() : void
    {
        MenuServiceLinks::Register("category", "One category", fn() => StoreMenuServices::CategoryChoices(), true,
            function (MenuItem $item, string $target, bool $sub) : ?array {
                $catID = (int)$target;
                $categories = StoreMenuServices::Categories();
                if (!isset($categories[$catID])) return array();
                $item->setHref(StoreMenuServices::CategoryAddress($catID));
                if ($sub) StoreMenuServices::AppendChildren($item, $catID);
                return null;
            });

        MenuServiceLinks::Register("categories", "All top categories", null, true,
            function (MenuItem $item, string $target, bool $sub) : ?array {
                $items = array();
                foreach (StoreMenuServices::Categories() as $catID => $category) {
                    if ($category["parentID"] !== 0) continue;
                    $top = new MenuItem($category["name"], StoreMenuServices::CategoryAddress($catID));
                    $top->enableTranslation(false);
                    if ($sub) StoreMenuServices::AppendChildren($top, $catID);
                    $items[] = $top;
                }
                return $items;
            });

        MenuServiceLinks::Register("sections", "Sections", null, false,
            function (MenuItem $item, string $target, bool $sub) : ?array {
                include_once("store/beans/SectionsBean.php");
                $item->setHref(Spark::Get(Config::LOCAL) . "/products/");
                StoreMenuServices::AppendList($item, new SectionsBean(), "section_title", "section");
                return null;
            }, fn() => CatalogParts::Enabled(CatalogParts::SECTIONS));

        MenuServiceLinks::Register("brands", "Brands", null, false,
            function (MenuItem $item, string $target, bool $sub) : ?array {
                include_once("store/beans/BrandsBean.php");
                $item->setHref(Spark::Get(Config::LOCAL) . "/products/");
                StoreMenuServices::AppendList($item, new BrandsBean(), "brand_name", "brand");
                return null;
            }, fn() => CatalogParts::Enabled(CatalogParts::BRANDS));
    }

    /**
     * @return array<int, array{name:string, parentID:int}>
     */
    public static function Categories() : array
    {
        if (is_array(StoreMenuServices::$categories)) return StoreMenuServices::$categories;
        include_once("store/beans/ProductCategoriesBean.php");
        $bean = new ProductCategoriesBean();
        $query = $bean->query("catID", "category_name", "parentID");
        $query->stmt->order("lft", OrderDirection::ASC);
        $query->exec();
        $result = array();
        while ($row = $query->next()) {
            $result[(int)$row["catID"]] = array("name" => (string)$row["category_name"], "parentID" => (int)$row["parentID"]);
        }
        $query->free();
        return StoreMenuServices::$categories = $result;
    }

    /**
     * The categories for the 'Target' of the admin: catID => "Книги / Романи"
     * @return array<string, string>
     */
    public static function CategoryChoices() : array
    {
        $categories = StoreMenuServices::Categories();
        $result = array();
        foreach ($categories as $catID => $category) {
            $names = array($category["name"]);
            $parentID = $category["parentID"];
            while ($parentID > 0 && isset($categories[$parentID])) {
                array_unshift($names, $categories[$parentID]["name"]);
                $parentID = $categories[$parentID]["parentID"];
            }
            $result[(string)$catID] = implode(" / ", $names);
        }
        return $result;
    }

    public static function CategoryAddress(int $catID) : string
    {
        include_once("store/utils/url/CategoryURL.php");
        $url = new CategoryURL();
        $url->setCategoryID($catID);
        $url->setCategoryName(StoreMenuServices::Categories()[$catID]["name"] ?? "");
        return $url->toString();
    }

    /**
     * The sub categories of '$catID' under '$item', each with its own
     */
    public static function AppendChildren(MenuItem $item, int $catID) : void
    {
        foreach (StoreMenuServices::Categories() as $childID => $category) {
            if ($category["parentID"] !== $catID) continue;
            $child = new MenuItem($category["name"], StoreMenuServices::CategoryAddress($childID));
            $child->enableTranslation(false);
            StoreMenuServices::AppendChildren($child, $childID);
            $item->append($child);
        }
    }

    /**
     * The rows of '$bean' (its order) under '$item': /products/?<parameter>=<the value of '$column'>
     */
    protected static function AppendList(MenuItem $item, DBTableBean $bean, string $column, string $parameter) : void
    {
        $query = $bean->query($column);
        if ($bean instanceof OrderedDataBean) $query->stmt->order("position", OrderDirection::ASC);
        else $query->stmt->order($column, OrderDirection::ASC);
        $query->exec();
        while ($row = $query->next()) {
            $value = (string)$row[$column];
            $url = new URL(Spark::Get(Config::LOCAL) . "/products/");
            $url->add(new URLParameter($parameter, $value));
            $child = new MenuItem($value, $url->toString());
            $child->enableTranslation(false);
            $item->append($child);
        }
        $query->free();
    }
}
