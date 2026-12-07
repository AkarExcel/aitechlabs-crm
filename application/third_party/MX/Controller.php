<?php

(defined('BASEPATH')) or exit('No direct script access allowed');

/**
 * AI Tech Labs Global CRM
 *
 * Proprietary software owned by AI Tech Labs Global.
 *
 * @package    AITechLabsGlobalCRM
 * @author     AI Tech Labs Global
 * @copyright  Copyright (c) 2026, AI Tech Labs Global
 */
class MX_Controller
{
    public $autoload = [];
    
    public function __construct()
    {
        $class = str_replace(CI::$APP->config->item('controller_suffix'), '', get_class($this));
        log_message('debug', $class . ' MX_Controller Initialized');
        Modules::$registry[strtolower($class)] = $this;
        
        /* copy a loader instance and initialize */
        $this->load = clone load_class('Loader');
        $this->load->initialize($this);
        
        /* autoload module items */
        $this->load->_autoloader($this->autoload);
    }
    
    public function __get($class)
    {
        return CI::$APP->$class;
    }
}
