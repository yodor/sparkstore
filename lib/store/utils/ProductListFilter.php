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
class ProductListFilter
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
            $qry->stmt->columns("pc.category_name", "pvl.order_counter", "pvl.view_counter");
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
            GROUP_CONCAT(CONCAT(a.name,':', cast(pcav.value as char)) ORDER BY a.attrID ASC SEPARATOR '<BR>')
            FROM product_class_attribute_values pcav
            JOIN product_class_attributes pca ON pca.pcaID = pcav.pcaID
            JOIN attributes a ON a.attrID = pca.attrID
            WHERE pcav.prodID = p.prodID )", "product_attributes");
            }
        }

        if ($display && CatalogParts::Enabled(CatalogParts::VARIANTS)) {
            $qry->stmt->alias("(SELECT
            GROUP_CONCAT(label SEPARATOR '<BR>') FROM
            (SELECT
                CONCAT(vo.option_name, ':', GROUP_CONCAT(vo.option_value ORDER BY vo.prodID, vo.pclsID ASC, vo.parentID ASC, vo.position ASC SEPARATOR ';')) as label,
                p1.prodID
                FROM product_variants pv
                JOIN variant_options vo ON vo.voID = pv.voID
                JOIN products p1 ON p1.prodID = pv.prodID
            GROUP BY vo.option_name
            ) AS temp WHERE temp.prodID = p.prodID)", "product_variants");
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
        $values = ProductListFilter::Values($values);
        if (isset($values["filter_brand"])) $stmt->where()->match("p.brand_name", $values["filter_brand"]);
        if (isset($values["filter_section"])) $stmt->where()->match("section_title", $values["filter_section"]);
        if (isset($values["filter_catID"])) $stmt->where()->match("p.catID", $values["filter_catID"]);
        if (isset($values["filter_class"])) $stmt->where()->match("class_name", $values["filter_class"]);
        if (isset($values["keyword"])) {
            //every word in one of the columns (KeywordSearchForm)
            $form = new KeywordSearchForm();
            $form->setColumns(ProductListFilter::SearchColumns());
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
        $query = ProductListFilter::Query(false);
        ProductListFilter::Apply($query->stmt, $values);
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
        $values = ProductListFilter::Values($values);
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
