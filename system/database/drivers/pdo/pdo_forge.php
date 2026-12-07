<?php
/**
 * AI Tech Labs Global CRM
 *
 * Proprietary software owned by AI Tech Labs Global.
 *
 * @package    AITechLabsGlobalCRM
 * @author     AI Tech Labs Global
 * @copyright  Copyright (c) 2026, AI Tech Labs Global
 */
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * PDO Forge Class
 *
 * @package		CodeIgniter
 * @subpackage	Drivers
 * @category	Database
 * @author		EllisLab Dev Team
 * @link		https://codeigniter.com/database/
 */
class CI_DB_pdo_forge extends CI_DB_forge {

	/**
	 * CREATE TABLE IF statement
	 *
	 * @var	string
	 */
	protected $_create_table_if	= FALSE;

	/**
	 * DROP TABLE IF statement
	 *
	 * @var	string
	 */
	protected $_drop_table_if	= FALSE;

}
