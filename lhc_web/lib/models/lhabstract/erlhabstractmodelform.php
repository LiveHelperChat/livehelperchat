<?php
#[\AllowDynamicProperties]
class erLhAbstractModelForm {

    use erLhcoreClassDBTrait;

    public static $dbTable = 'lh_abstract_form';

    public static $dbTableId = 'id';

    public static $dbSessionHandler = 'erLhcoreClassAbstract::getSession';

    public static $dbSortOrder = 'DESC';

	public function getState()
	{
		$stateArray = array (
			'id'         	=> $this->id,
			'name'  		=> $this->name,
			'content'  		=> $this->content,
			'recipient'  	=> $this->recipient,
			'active' 		=> $this->active,
			'name_attr' 	=> $this->name_attr,
			'intro_attr' 	=> $this->intro_attr,
			'xls_columns' 	=> $this->xls_columns,
			'pagelayout' 	=> $this->pagelayout,
			'post_content' 	=> $this->post_content,
			'configuration' => $this->configuration,
			'form_type'     => $this->form_type,
			'agent_evaluation' => $this->agent_evaluation,
			'alias'         => $this->alias,
			'created_at' => $this->created_at,
			'updated_at' => $this->updated_at,
			'muser_id' => $this->muser_id,
		);

		return $stateArray;
	}

	public function __toString()
	{
		return $this->name;
	}

   	public function getFields()
   	{
        return include('lib/core/lhabstract/fields/erlhabstractmodelform.php');
	}

    public function dependJs()
    {
        return "<script type=\"text/javascript\" src=\"".erLhcoreClassDesign::designJS('js/colorpicker.js;js/ace/ace.js')."\"></script>
        <script>
        $(function() {
            ace.config.set('basePath', '".erLhcoreClassDesign::design('js/ace') . "');
            $('textarea[data-editor]').each(function() {
                var textarea = $(this);
                var mode = textarea.data('editor');
                var editDiv = $('<div>', {
                    width: '100%',
                    height: '200px',
                    id: 'ace-'+textarea.attr('name')
                }).insertBefore(textarea);
                textarea.css('display', 'none');
                var editor = ace.edit(editDiv[0]);
                editor.renderer.setShowGutter(true);
                editor.getSession().setValue(textarea.val());
                editor.getSession().setMode('ace/mode/'+mode);
                editor.setOptions({
                    autoScrollEditorIntoView: true,
                    copyWithEmptySelection: true,
                });
                editor.setTheme('ace/theme/github');
                // copy back to textarea on form submit...
                textarea.closest('form').submit(function() {
                    textarea.val(editor.getSession().getValue());
                })
            });
        });
        </script>";
    }

	public function getModuleTranslations()
	{
	    $metaData = array(
			'path' => array(),
				'permission_delete' => array('module' => 'lhform','function' => 'delete_fm'), 'permission' => array('module' => 'lhform','function' => 'view_fm'), 'permission_edit' => array('module' => 'lhform','function' => 'manage_fm'),
				'name' => erTranslationClassLhTranslation::getInstance()->getTranslation('abstract/browserofferinvitation','Forms list')
			);
	    
	    /**
	     * Get's executed before permissions check. It can redirect to frontpage throw permission exception etc
	     * */
	    erLhcoreClassChatEventDispatcher::getInstance()->dispatch('feature.can_use_forms', array('object_meta_data' => & $metaData));
	    
		return $metaData;
	}

	public function __get($var)
	{
	   switch ($var) {
	   	case 'left_menu':
	   	       $this->left_menu = '';
	   		   return $this->left_menu;

	   	case 'content_rendered':
	   			return erLhcoreClassFormRenderer::renderForm($this);

	   	case 'content_rendered_admin':
	   			return erLhcoreClassFormRenderer::renderForm($this, true);

	   	case 'xls_columns_data':
	   			$parts = explode('||',$this->xls_columns);
	   			$totalParts = array();
	   			
	   			foreach ($parts as $part) {
	   				$subParts = explode(';', $part);
	   				$dataParts = array();
	   				foreach ($subParts as $subPart) {
	   					$data = explode('=', $subPart);
	   					$dataParts[$data[0]] = $data[1];
	   				}
	   				$totalParts[] = $dataParts;
	   			}
	   			
	   			return $this->xls_columns_data = $totalParts;

	   	case 'url_argument':
	   			return $this->getUrlArgument();

	   	case 'hide_delete':
	   			return $this->hide_delete = !erLhcoreClassUser::instance()->hasAccessTo('lhform','delete_fm');

       case 'configuration_array':
           $attr = str_replace('_array','',$var);
           if (!empty($this->{$attr})) {
               $jsonData = json_decode($this->{$attr},true);
               if ($jsonData !== null) {
                   $this->{$var} = $jsonData;
               } else {
                   $this->{$var} = array();
               }
           } else {
               $this->{$var} = array();
           }
           return $this->{$var};

	   	default:
	   		break;
	   }
	}

    public function beforeUpdate()
    {
        $this->configuration = json_encode($this->configuration_array);
    }

    public function validateInput($params)
    {
        $this->alias = trim((string)$this->alias);

        if ($this->alias !== '') {
            if (is_numeric($this->alias) || !preg_match('/^[a-zA-Z0-9_\-]+$/', $this->alias)) {
                $params['errors']['alias'] = erTranslationClassLhTranslation::getInstance()->getTranslation('abstract/form','Alias can contain only letters, numbers, dashes and underscores and can not be numeric.');
            } elseif (self::getCount(array('filter' => array('alias' => $this->alias), 'filternot' => array('id' => (int)$this->id))) > 0) {
                $params['errors']['alias'] = erTranslationClassLhTranslation::getInstance()->getTranslation('abstract/form','Form with this alias already exists.');
            }
        }
    }

    /**
     * Value used in public form URLs. Alias if it's set, otherwise ID.
     */
    public function getUrlArgument()
    {
        return $this->alias != '' ? $this->alias : (int)$this->id;
    }

    public static function getUrlArgumentById($id)
    {
        $form = self::fetch((int)$id);
        return $form instanceof self ? $form->getUrlArgument() : (int)$id;
    }

    /**
     * Fetches form by public URL argument. Works the same way as theme alias.
     * Numeric value is form ID, it's rejected if form has an alias. Otherwise value is form alias.
     */
    public static function fetchByArgument($argument)
    {
        if (!is_scalar($argument) || (string)$argument === '') {
            return false;
        }

        if (is_numeric($argument)) {
            $form = self::fetch((int)$argument);
            // Don't expose form which has alias
            if ($form instanceof self && $form->alias != '') {
                return false;
            }
            return $form;
        }

        if (!preg_match('/^[a-zA-Z0-9_\-]+$/', (string)$argument)) {
            return false;
        }

        return self::findOne(array('filter' => array('alias' => (string)$argument)));
    }

    public function beforeSave()
    {
        $this->configuration = json_encode($this->configuration_array);
    }

    public $alias = '';

    const FORM_TYPE_PUBLIC = 0;
    const FORM_TYPE_INTERNAL = 1;

   	public $id = null;
	public $name = '';
	public $content = '';
	public $active = 1;
	public $recipient = '';
	public $name_attr = '';
	public $intro_attr = '';
	public $xls_columns = '';
	public $pagelayout = '';
	public $post_content = '';
	public $configuration = '';
	public $form_type = self::FORM_TYPE_PUBLIC;
	// Form is used to evaluate an operator
	public $agent_evaluation = 0;

	public $hide_add = false;

    public $created_at = 0;
    public $updated_at = 0;
    public $muser_id = 0;
}

?>