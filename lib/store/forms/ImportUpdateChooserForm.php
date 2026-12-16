<?php
include_once("forms/InputForm.php");

class ImportUpdateChooserForm extends InputForm
{

    public function __construct()
    {
        parent::__construct();


        //the edit file of the products (ProductEditCSV) - read by its header, its type as the server finds it:
        //a ';' file is plain text
        $field = DataInputFactory::Create(InputType::SESSION_FILE, "update_file", "Select CSV update file", 1);
        $field->getProcessor()->setTransactBeanItemLimit(1);
        $arrValidator = $field->getValidator();
        if ($arrValidator instanceof ArrayInputValidator) {
            $validator = $arrValidator->getItemValidator();
            if ($validator  instanceof UploadDataValidator) {
                $validator->setAcceptMimes(array("text/csv", "text/plain"));
            }
        }

        $this->addInput($field);


    }


}