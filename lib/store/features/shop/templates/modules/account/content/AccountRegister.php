<?php
include_once("store/features/shop/templates/modules/account/content/AccountContent.php");
include_once("store/features/shop/forms/RegisterClientInputForm.php");
include_once("store/features/shop/forms/processors/RegisterClientFormProcessor.php");
include_once("components/InlineScript.php");
include_once("forms/renderers/LoginFormRenderer.php");

/**
 * Registration of a new client - the activation mail is sent by RegisterClientFormProcessor
 */
class AccountRegister extends AccountContent
{
    protected ?InputForm $form = null;

    public function initialize() : void
    {
        SparkPage::Instance()->head()->addJS(Spark::Get(Config::SPARK_LOCAL) . "/js/LoginForm.js");
        SparkPage::Instance()->head()->addJS(Spark::Get(StoreConfig::STORE_LOCAL) . "/js/RegisterForm.js");
        SparkPage::Instance()->head()->addTexts("The passwords do not match", "At least 6 characters", ...LoginFormScript::SCRIPT_TEXTS);

        $this->form = new RegisterClientInputForm();
        $this->form->getInput("token")->setValue(Module::Active()->getAuthenticator()->produceLoginToken());

        $renderer = new FormRenderer($this->form);
        $renderer->setAttribute("autocomplete", "off");
        $renderer->getSubmitButton()->setContents(tr("Registration"));

        $component = new Container(false);
        $component->setComponentClass("register_component");
        $component->items()->append($renderer);
        $this->addColumn(AccountContent::Column(tr("New registration"), $component, "register"));

        $script = new InlineScript(true);
        $name = Spark::ScriptValue($this->form->getName());
        $script->setCode("const register_form = new RegisterForm(); register_form.setName($name); register_form.initialize();");
        $component->items()->append($script);
    }

    public function processInput() : void
    {
        parent::processInput();

        $proc = new RegisterClientFormProcessor();
        $proc->process($this->form);

        if ($proc->getStatus() == IFormProcessor::STATUS_OK) {
            $this->redirect("register/complete");
        }
        else if ($proc->getStatus() == IFormProcessor::STATUS_ERROR) {
            sleep(3);
            Session::SetAlert($proc->getMessage());
        }
    }

    protected function getContentTitle() : string
    {
        return tr("Registration");
    }
}
