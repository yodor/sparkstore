<?php
include_once("templates/content/BeanEditor.php");
include_once("store/beans/ProductClassesBean.php");
include_once("store/forms/ProductClassInputForm.php");
include_once("templates/content/BeanList.php");
include_once("templates/TemplateBeanContent.php");
include_once("store/templates/modules/admin/content/ClassesBoard.php");

if (URL::Current()->contains("editID")) {
    $config = BeanEditor::Configure(ProductClassesBean::class, ProductClassInputForm::class);
}
else {
    //the cards of the classes and the attributes (a BeanList before)
    $config = TemplateConfig::Factory();
    $config->contentClass = ClassesBoard::class;
}