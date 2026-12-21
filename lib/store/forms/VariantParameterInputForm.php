<?php
include_once("forms/InputForm.php");
include_once("input/DataInputFactory.php");
include_once("input/validators/SingleScriptValidator.php");

class VariantParameterInputForm extends InputForm
{

    public function __construct()
    {

        parent::__construct();

        $field = DataInputFactory::Create(InputType::TEXT, "option_value", "Parameter", 1);
        $field->setValidator(new SingleScriptValidator());
        $this->addInput($field);
        $field->enableTranslator(TRUE);

    }

}