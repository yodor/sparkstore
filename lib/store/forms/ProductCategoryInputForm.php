<?php
include_once("input/validators/SingleScriptValidator.php");
include_once("forms/InputForm.php");
include_once("forms/SEOInputGroup.php");
include_once("store/beans/ProductCategoriesBean.php");
include_once("store/beans/ProductCategoryPhotosBean.php");

class ProductCategoryInputForm extends InputForm
{

    public function __construct()
    {
        parent::__construct();

        $field = DataInputFactory::Create(InputType::TEXT, "category_name", "Category Name", 1);
        //one alphabet per word (no Latin look-alikes in a Cyrillic word)
        $field->setValidator(new SingleScriptValidator());
        $this->addInput($field);

        $field = DataInputFactory::Create(InputType::NESTED_SELECT, "parentID", "Parent Category", 1);

        $pcats = new ProductCategoriesBean();

        $rend = $field->getRenderer();

        $rend->setIterator(new SelectQuery($pcats->selectTree(array("category_name")), $pcats->key(), $pcats->table()));
        $rend->getItemRenderer()->setValueKey($pcats->key());
        $rend->getItemRenderer()->setLabelKey("category_name");
        $rend->setDefaultOption("--- TOP ---", "0");

        $this->addInput($field);

        $field = DataInputFactory::Create(InputType::MCE_TEXTAREA, "category_description", "Description (up to 2000 characters)", 0);
        $this->addInput($field);

        $field = DataInputFactory::Create(InputType::TEXT, "conversionID", "Conversion Tag", 0);
        $field->getRenderer()->input()->setAttribute("size", "50em");
        $field->getRenderer()->input()->setAttribute("placeholder", "AW-CONVERSION_ID/CONVERSION_LABEL");
        $this->addInput($field);

        $field = DataInputFactory::Create(InputType::SESSION_IMAGE, "photo", "Photo", 0);
        $field->getProcessor()->setTransactBean(new ProductCategoryPhotosBean());
        $field->getProcessor()->setTransactBeanItemLimit(1);

        $this->addInput($field);

        $this->getInput("category_name")->enableTranslator(TRUE);

        SEOInputGroup::AddTo($this);
    }

}