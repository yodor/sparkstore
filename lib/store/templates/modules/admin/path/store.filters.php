<?php
include_once("store/templates/modules/admin/content/FiltersBoard.php");

//the filters of the product lists and how each is shown (CatalogFilters)
$config = TemplateConfig::Factory();
$config->contentClass = FiltersBoard::class;
