<?php
include_once("store/beans/ProductsBean.php");
include_once("store/beans/ProductCategoriesBean.php");
include_once("store/utils/CatalogParts.php");
include_once("forms/KeywordSearchForm.php");

/**
 * The products list of the admin and its filter in one place - the list (ProductsList) shows it, a feed made from a
 * filter (ProductFeedsBean) reads the same products later: the category, brand, section, class and the keyword
 * search, as the filter form of the list sends them (NAMES).
 */
class ProductsListQuery
{
    //the values of the filter - the inputs of the search form of the list
    const array NAMES = array("filter_catID", "filter_brand", "filter_section", "filter_class", "keyword");

    /**
     * The columns the keyword is searched in (those of the enabled catalog parts)
     * @return string[]
     */
    public static function SearchColumns() : array
    {
        $columns = array("p.product_name", "category_name", "p.prodID", "p.price");
        if (CatalogParts::Enabled(CatalogParts::CLASSES)) $columns[] = "class_name";
        if (CatalogParts::Enabled(CatalogParts::BRANDS)) $columns[] = "p.brand_name";
        if (CatalogParts::Enabled(CatalogParts::SECTIONS)) $columns[] = "section_title";
        return $columns;
    }

    /**
     * The query of the list - with the tables the filter reads. '$display': the columns the list shows (photo,
     * category path, attributes, variants), else the product ids only.
     * @throws Exception
     */
    public static function Query(bool $display = true) : SelectQuery
    {
        $bean = new ProductsBean();
        $qry = $bean->query();
        $qry->stmt->columns("p.prodID");
        $qry->stmt->from(" products p ")
            ->leftJoin("product_categories pc")->on("pc.catID = p.catID");

        if ($display) {
            $qry->stmt->columns("p.product_name", "p.visible", "p.price", "p.promo_price", "p.stock_amount",
                                "p.insert_date", "p.update_date", "p.catID");
            $qry->stmt->alias("(SELECT pp.ppID FROM product_photos pp WHERE pp.prodID = p.prodID ORDER BY pp.position ASC LIMIT 1)", "cover_photo");
            $qry->stmt->columns("pc.category_name");
            //the views of the product page and the ordered pieces (product_view_log) - 0 before the first view
            $qry->stmt->alias("COALESCE(pvl.view_counter, 0)", "view_counter");
            $qry->stmt->alias("COALESCE(pvl.order_counter, 0)", "order_counter");
            //the category with its parents (Books > Fiction > Novels) - shown in the category column
            $qry->stmt->alias("(SELECT GROUP_CONCAT(parent.category_name ORDER BY parent.lft SEPARATOR ' > ')
            FROM product_categories node JOIN product_categories parent ON node.lft BETWEEN parent.lft AND parent.rgt
            WHERE node.catID = p.catID)", "category_path");
            $qry->stmt->from()->leftJoin("product_view_log pvl")->on("pvl.prodID = p.prodID");
            if (CatalogParts::Enabled(CatalogParts::BRANDS)) {
                $qry->stmt->columns("p.brand_name");
            }
        }

        if (CatalogParts::Enabled(CatalogParts::CLASSES)) {
            $qry->stmt->from()->leftJoin("product_classes pcls")->on("pcls.pclsID = p.pclsID");
            if ($display) {
                $qry->stmt->columns("pcls.class_name");
                $qry->stmt->alias("(SELECT
            GROUP_CONCAT(CONCAT(a.name, ': ', cast(pcav.value as char)) ORDER BY a.attrID ASC SEPARATOR '<BR>')
            FROM product_class_attribute_values pcav
            JOIN product_class_attributes pca ON pca.pcaID = pcav.pcaID
            JOIN attributes a ON a.attrID = pca.attrID
            WHERE pcav.prodID = p.prodID )", "product_attributes");
            }
        }

        if ($display && CatalogParts::Enabled(CatalogParts::VARIANTS)) {
            //per product and option: 'Colour: White, Blue' - the options in the order of the product page (class,
            //own, main), the values in their order; grouped by product and option (it grouped by the option name only,
            //of all the products - each list showed the values of every product with that option)
            $qry->stmt->alias("(SELECT GROUP_CONCAT(t.label ORDER BY t.k1, t.k2, t.k3 SEPARATOR '<BR>') FROM
            (SELECT pv.prodID,
                CONCAT(o.option_name, ': ', GROUP_CONCAT(vo.option_value ORDER BY vo.position ASC SEPARATOR ', ')) AS label,
                (o.pclsID IS NULL) AS k1, (o.prodID IS NULL) AS k2, o.position AS k3
                FROM product_variants pv
                JOIN variant_options vo ON vo.voID = pv.voID
                JOIN variant_options o ON o.voID = vo.parentID
                GROUP BY pv.prodID, o.voID
            ) AS t WHERE t.prodID = p.prodID)", "product_variants");
        }

        if (CatalogParts::Enabled(CatalogParts::SECTIONS)) {
            //the sections of a product, and section_title for the section filter and the keyword search
            if ($display) $qry->stmt->alias("GROUP_CONCAT(DISTINCT s.section_title SEPARATOR '<BR>')", "sections");
            $qry->stmt->from()
                ->leftJoin("product_sections ps")->on("ps.prodID = p.prodID")
                ->leftJoin("sections s")->on("s.secID = ps.secID");
            $qry->stmt->group_by = " p.prodID ";
        }
        return $qry;
    }

    /**
     * The values of the filter in '$source' (the request: $_GET) - the set ones only, those of the enabled parts
     * @return array<string, string|int>
     */
    public static function Values(array $source) : array
    {
        $values = array();
        $catID = (int)($source["filter_catID"] ?? 0);
        if ($catID > 0) $values["filter_catID"] = $catID;
        $parts = array("filter_brand" => CatalogParts::BRANDS, "filter_section" => CatalogParts::SECTIONS,
                       "filter_class" => CatalogParts::CLASSES);
        foreach ($parts as $name => $part) {
            $value = trim((string)($source[$name] ?? ""));
            if ($value !== "" && CatalogParts::Enabled($part)) $values[$name] = $value;
        }
        $keyword = trim((string)($source["keyword"] ?? ""));
        if ($keyword !== "") $values["keyword"] = $keyword;
        return $values;
    }

    /**
     * The filter '$values' (Values()) on the list query '$stmt' (Query())
     * @throws Exception
     */
    public static function Apply(SQLSelect $stmt, array $values) : void
    {
        $values = ProductsListQuery::Values($values);
        if (isset($values["filter_brand"])) $stmt->where()->match("p.brand_name", $values["filter_brand"]);
        if (isset($values["filter_section"])) $stmt->where()->match("section_title", $values["filter_section"]);
        if (isset($values["filter_catID"])) $stmt->where()->match("p.catID", $values["filter_catID"]);
        if (isset($values["filter_class"])) $stmt->where()->match("class_name", $values["filter_class"]);
        if (isset($values["keyword"])) {
            //every word in one of the columns (KeywordSearchForm)
            $form = new KeywordSearchForm();
            $form->setColumns(ProductsListQuery::SearchColumns());
            $form->getInput("keyword")->setValue($values["keyword"]);
            $form->prepareClauseCollection("OR")->copyTo($stmt->where());
        }
    }

    /**
     * The ids of the products of the filter '$values', in the order of their ids
     * @return int[]
     * @throws Exception
     */
    public static function ProductIDs(array $values) : array
    {
        $query = ProductsListQuery::Query(false);
        ProductsListQuery::Apply($query->stmt, $values);
        $query->stmt->order("p.prodID", OrderDirection::ASC);
        $query->exec();
        $ids = array();
        while ($row = $query->next()) $ids[] = (int)$row["prodID"];
        $query->free();
        return $ids;
    }

    /**
     * The filter in words - "Category: Books, Brand: Atlas, 'word'" ("" without a filter)
     * @throws Exception
     */
    public static function Describe(array $values) : string
    {
        $values = ProductsListQuery::Values($values);
        $parts = array();
        if (isset($values["filter_catID"])) {
            $name = (string)(new ProductCategoriesBean())->getValue((int)$values["filter_catID"], "category_name");
            $parts[] = tr("Category") . ": " . ($name !== "" ? $name : "#" . $values["filter_catID"]);
        }
        if (isset($values["filter_brand"])) $parts[] = tr("Brand") . ": " . $values["filter_brand"];
        if (isset($values["filter_section"])) $parts[] = tr("Section") . ": " . $values["filter_section"];
        if (isset($values["filter_class"])) $parts[] = tr("Product Class") . ": " . $values["filter_class"];
        if (isset($values["keyword"])) $parts[] = "\"" . $values["keyword"] . "\"";
        return implode(", ", $parts);
    }
}
