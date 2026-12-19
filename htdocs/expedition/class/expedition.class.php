<?php
/* Copyright (C) 2003-2008	Rodolphe Quiedeville	<rodolphe@quiedeville.org>
 * Copyright (C) 2005-2012	Regis Houssin			<regis.houssin@inodbox.com>
 * Copyright (C) 2007		Franky Van Liedekerke	<franky.van.liedekerke@telenet.be>
 * Copyright (C) 2006-2012	Laurent Destailleur		<eldy@users.sourceforge.net>
 * Copyright (C) 2011-2020	Juanjo Menent			<jmenent@2byte.es>
 * Copyright (C) 2013       Florian Henry		  	<florian.henry@open-concept.pro>
 * Copyright (C) 2014		Cedric GROSS			<c.gross@kreiz-it.fr>
 * Copyright (C) 2014-2015  Marcos García           <marcosgdf@gmail.com>
 * Copyright (C) 2014-2017  Francis Appels          <francis.appels@yahoo.com>
 * Copyright (C) 2015       Claudio Aschieri        <c.aschieri@19.coop>
 * Copyright (C) 2016-2024	Ferran Marcet			<fmarcet@2byte.es>
 * Copyright (C) 2018       Nicolas ZABOURI			<info@inovea-conseil.com>
 * Copyright (C) 2018-2026  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2020       Lenin Rivas         	<lenin@leninrivas.com>
 * Copyright (C) 2024-2026	MDW						<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024		William Mead			<william.mead@manchenumerique.fr>
 * Copyright (C) 2025-2026	Nick Fragoulis
 * Copyright (C) 2026		Pierre Ardoin			<developpeur@lesmetiersdubatiment.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 *  \file       htdocs/expedition/class/expedition.class.php
 *  \ingroup    expedition
 *  \brief      File of class managing the shipments
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';
require_once DOL_DOCUMENT_ROOT."/expedition/class/expeditionligne.class.php";
require_once DOL_DOCUMENT_ROOT.'/core/class/commonincoterm.class.php';
if (isModEnabled("propal")) {
	require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';
}
if (isModEnabled('order')) {
	require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
}
require_once DOL_DOCUMENT_ROOT.'/expedition/class/expeditionlinebatch.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/commonsignedobject.class.php';
require_once DOL_DOCUMENT_ROOT.'/subtotals/class/commonsubtotal.class.php';

/**
 *	Class to manage shipments
 * @property	int				$signed_status
 * @static		array<int>		$SIGNED_STATUSES
 */
class Expedition extends CommonObject
{
	use CommonIncoterm;
	use CommonSignedObject;
	use CommonSubtotal;

	/**
	 * @var string ID to identify managed object
	 */
	public $element = "shipping";

	/**
	 * @var string Field with ID of parent key if this field has a parent
	 */
	public $fk_element = "fk_expedition";

	/**
	 * @var string Name of table without prefix where object is stored
	 */
	public $table_element = "expedition";

	/**
	 * @var string    Name of subtable line
	 */
	public $table_element_line = "expeditiondet";

	/**
	 * @var string    Name of subtable class that manage subtable lines
	 */
	public $class_element_line = 'ExpeditionLigne';

	/**
	 * @var string String with name of icon for myobject. Must be the part after the 'object_' into object_myobject.png
	 */
	public $picto = 'dolly';


	/**
	 * @var array<string,array{type:string,label:string,enabled:int<0,2>|string,position:int,visible:int<-6,6>|string,langfile?:string,notnull?:int<-1,1>,noteditable?:int<0,1>,alwayseditable?:int<0,1>|string,default?:string|int,index?:int<0,1>,foreignkey?:string,searchall?:int<0,1>,isameasure?:int<0,1>,css?:string,cssview?:string,csslist?:string,help?:string,helplist?:string,showoncombobox?:int<0,4>|string,disabled?:int<0,1>|string,arrayofkeyval?:array<int|string,string>,autofocusoncreate?:int<0,1>,comment?:string,copytoclipboard?:int<1,2>,validate?:int<0,1>|string,showonheader?:int<0,1>,searchmulti?:int<0,1>,picto?:string,required?:int<0,1>,placeholder?:string}>  Array with all fields and their property. Do not use it as a static var. It may be modified by constructor.
	 */
	public $fields = array(
		'ref' => array('type' => 'varchar(30)', 'label' => 'Ref', 'enabled' => 1, 'visible' => -1, 'notnull' => 1, 'showoncombobox' => 1, 'position' => 10),
		'ref_customer' => array('type' => 'varchar(255)', 'label' => 'RefCustomer', 'enabled' => 1, 'visible' => -1, 'position' => 15),
		'fk_soc' => array('type' => 'integer:Societe:societe/class/societe.class.php', 'label' => 'ThirdParty', 'enabled' => 'isModEnabled("societe")', 'visible' => -1, 'notnull' => 1, 'position' => 20),
		'fk_projet' => array('type' => 'integer:Project:projet/class/project.class.php:1', 'label' => 'Project', 'enabled' => "isModEnabled('project')", 'visible' => -1, 'position' => 25),
		'date_creation' => array('type' => 'datetime', 'label' => 'DateCreation', 'enabled' => 1, 'visible' => -2, 'position' => 30),
		'date_valid' => array('type' => 'datetime', 'label' => 'DateValidation', 'enabled' => 1, 'visible' => -1, 'position' => 35),
		'date_delivery' => array('type' => 'datetime', 'label' => 'DateDeliveryPlanned', 'langfile' => 'sendings', 'enabled' => 1, 'visible' => -1, 'position' => 40),
		'date_expedition' => array('type' => 'datetime', 'label' => 'DateShipping', 'langfile' => 'sendings', 'enabled' => 1, 'visible' => -1, 'position' => 45),
		'tracking_number' => array('type' => 'varchar(50)', 'label' => 'TrackingNumber', 'langfile' => 'sendings', 'enabled' => 1, 'visible' => -1, 'position' => 50),
		'billed' => array('type' => 'smallint', 'label' => 'Billed', 'enabled' => 1, 'visible' => -1, 'position' => 55, 'arrayofkeyval' => array(0 => 'No', 1 => 'Yes')),
		'weight' => array('type' => 'double', 'label' => 'Weight', 'enabled' => 1, 'visible' => -1, 'position' => 60, 'isameasure' => 1),
		'weight_units' => array('type' => 'integer', 'label' => 'WeightUnits', 'langfile' => 'products', 'enabled' => 1, 'visible' => -1, 'position' => 61, 'arrayofkeyval' => array(3 => 'WeightUnitton', 0 => 'WeightUnitkg', -3 => 'WeightUnitg', -6 => 'WeightUnitmg', 98 => 'WeightUnitounce', 99 => 'WeightUnitpound')),
		'height' => array('type' => 'double', 'label' => 'Height', 'enabled' => 1, 'visible' => -1, 'position' => 65, 'isameasure' => 1),
		'width' => array('type' => 'double', 'label' => 'Width', 'enabled' => 1, 'visible' => -1, 'position' => 66, 'isameasure' => 1),
		'size' => array('type' => 'double', 'label' => 'Depth', 'enabled' => 1, 'visible' => -1, 'position' => 67, 'isameasure' => 1),
		'size_units' => array('type' => 'integer', 'label' => 'SizeUnits', 'langfile' => 'products', 'enabled' => 1, 'visible' => -1, 'position' => 68, 'arrayofkeyval' => array(0 => 'SizeUnitm', -1 => 'SizeUnitdm', -2 => 'SizeUnitcm', -3 => 'SizeUnitmm', 98 => 'SizeUnitfoot', 99 => 'SizeUnitinch')),
		'fk_user_author' => array('type' => 'integer:User:user/class/user.class.php', 'label' => 'UserAuthor', 'enabled' => 1, 'visible' => -2, 'position' => 300),
		'tms' => array('type' => 'timestamp', 'label' => 'DateModification', 'enabled' => 1, 'visible' => -2, 'notnull' => 1, 'position' => 305),
		'fk_statut' => array('type' => 'smallint', 'label' => 'Status', 'enabled' => 1, 'visible' => -1, 'position' => 500, 'arrayofkeyval' => array(-1 => 'StatusSendingCanceled', 0 => 'StatusSendingDraft', 1 => 'StatusSendingValidated', 2 => 'StatusSendingProcessed')),
	);

	/**
	 * @var int ID of user author
	 * @deprecated use $user_creation_id
	 */
	public $user_author_id;

	/**
	 * @var ?int ID of user author
	 * @deprecated use $user_creation_id
	 */
	public $fk_user_author;

	/**
	 * @var ?int ID of user who validates
	 * @deprecated use $user_validation_id
	 */
	public $fk_user_valid;

	/**
	 * @var ?int
	 */
	public $socid;

	/**
	 * @var string Customer ref
	 * @deprecated
	 * @see $ref_customer
	 */
	public $ref_client;

	/**
	 * @var ?string Customer ref
	 */
	public $ref_customer;

	/**
	 * @var int warehouse id
	 */
	public $entrepot_id;

	/**
	 * @var ?string Tracking number
	 */
	public $tracking_number;

	/**
	 * @var ?string Tracking url
	 */
	public $tracking_url;
	/**
	 * @var int<0,1>
	 */
	public $billed = 0;

	/**
	 * @var null|int|float|''
	 */
	public $trueWeight;
	/**
	 * @var ?int
	 */
	public $weight_units;
	/**
	 * @var null|int|float|''
	 */
	public $trueWidth;
	/**
	 * @var ?int
	 */
	public $width_units;
	/**
	 * @var null|int|float|''
	 */
	public $trueHeight;
	/**
	 * @var ?int
	 */
	public $height_units;
	/**
	 * @var null|int|float|''
	 */
	public $trueDepth;
	/**
	 * @var ?int
	 */
	public $depth_units;
	/**
	 * @var null|string A denormalized value ex '1x2x4'
	 */
	public $trueSize;

	/**
	 * @var int
	 */
	public $livraison_id;

	/**
	 * @var float
	 */
	public $multicurrency_subprice;

	/**
	 * @var null|int|string
	 */
	public $size_units;

	/**
	 * @var null|int|string
	 */
	public $sizeH;

	/**
	 * @var int|string
	 */
	public $sizeS;

	/**
	 * @var int|string
	 */
	public $sizeW;

	/**
	 * @var int|string
	 */
	public $weight;

	/**
	 * @var int|string 	Date delivery planned (the real date of reception is managed only when the delivery receipt feature is on)
	 */
	public $date_delivery;

	/**
	 * @var int|string
	 * @deprecated Use $dateshipping
	 * @see $date_shipping
	 */
	public $date;

	/**
	 * @var int|string
	 * @deprecated Use $dateshipping
	 * @see $date_shipping
	 */
	public $date_expedition;

	/**
	 * Effective delivery date
	 * @var int|string
	 */
	public $date_shipping;

	/**
	 * @var int|string date_valid
	 */
	public $date_valid;

	/**
	 * @var string[]
	 */
	public $meths;
	/**
	 * @var array<int,array{rowid:int,code:string,libelle:string,description:string,tracking:string,active:int}>
	 */
	public $listmeths; // List of carriers

	/**
	 * @var int ID of order
	 */
	public $commande_id;

	/**
	 * @var Commande order
	 */
	public $commande;

	/**
	 * @var array<int, ExpeditionLigne> array of shipping lines
	 */
	public $lines = array();

	// Multicurrency
	/**
	 * @var int Currency ID
	 */
	public $fk_multicurrency;

	/**
	 * @var string multicurrency code
	 */
	public $multicurrency_code;
	/**
	 * @var ?float
	 */
	public $multicurrency_tx;
	/**
	 * @var float
	 */
	public $multicurrency_total_ht;
	/**
	 * @var float
	 */
	public $multicurrency_total_tva;
	/**
	 * @var float
	 */
	public $multicurrency_total_ttc;

	/**
	 * Draft status
	 */
	const STATUS_DRAFT = 0;

	/**
	 * Validated status
	 * -> parcel is ready to be sent
	 * prev status : draft
	 * next status : closed or shipment_in_progress
	 */
	const STATUS_VALIDATED = 1;

	/**
	 * Expedition in progress
	 * -> package exit the warehouse and is now
	 *    in the truck or into the hand of the deliverer
	 * prev status : validated
	 * next status : closed
	 */
	const STATUS_SHIPMENT_IN_PROGRESS = 3;

	/**
	 * Closed status
	 * -> parcel was received by customer / end of process
	 * prev status : validated or shipment_in_progress
	 */
	const STATUS_CLOSED = 2;

	/**
	 * Canceled status
	 */
	const STATUS_CANCELED = -1;

	/**
	 *	Constructor
	 *
	 *  @param		DoliDB		$db      Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;

		$this->ismultientitymanaged = 1;
		$this->isextrafieldmanaged = 1;

		// List of long language codes for status
		$this->labelStatus = array();
		$this->labelStatus[-1] = 'StatusSendingCanceled';
		$this->labelStatus[0]  = 'StatusSendingDraft';
		$this->labelStatus[1]  = 'StatusSendingValidated';
		$this->labelStatus[2]  = 'StatusSendingProcessed';

		// List of short language codes for status
		$this->labelStatusShort = array();
		$this->labelStatusShort[-1] = 'StatusSendingCanceledShort';
		$this->labelStatusShort[0]  = 'StatusSendingDraftShort';
		$this->labelStatusShort[1]  = 'StatusSendingValidatedShort';
		$this->labelStatusShort[2]  = 'StatusSendingProcessedShort';
	}

	/**
	 *	Return next expedition ref
	 *
	 *	@param	Societe		$soc	Thirdparty object
	 *	@return string				Free reference for expedition
	 */
	public function getNextNumRef($soc)
	{
		global $langs, $conf;
		$langs->load("sendings");

		if (getDolGlobalString('EXPEDITION_ADDON_NUMBER')) {
			$mybool = false;

			$file = getDolGlobalString('EXPEDITION_ADDON_NUMBER') . ".php";
			$classname = getDolGlobalString('EXPEDITION_ADDON_NUMBER');

			// Include file with class
			$dirmodels = array_merge(array('/'), (array) $conf->modules_parts['models']);

			foreach ($dirmodels as $reldir) {
				$dir = dol_buildpath($reldir."core/modules/expedition/");

				// Load file with numbering class (if found)
				$mybool = ((bool) @include_once $dir.$file) || $mybool;
			}

			if (!$mybool) {
				dol_print_error(null, "Failed to include file ".$file);
				return '';
			}

			$obj = new $classname();
			'@phan-var-force ModelNumRefExpedition $obj';
			/** @var ModelNumRefExpedition $obj */
			$numref = $obj->getNextValue($soc, $this);

			if ($numref != "") {
				return $numref;
			} else {
				dol_print_error($this->db, get_class($this)."::getNextNumRef ".$obj->error);
				return "";
			}
		} else {
			print $langs->trans("Error")." ".$langs->trans("Error_EXPEDITION_ADDON_NUMBER_NotDefined");
			return "";
		}
	}

	/**
	 *  Create expedition en base
	 *
	 *  @param	User	$user       Object du user qui cree
	 * 	@param		int		$notrigger	1=Does not execute triggers, 0= execute triggers
	 *  @return int 				Return integer <0 si erreur, id expedition creee si ok
	 */
	public function create($user, $notrigger = 0)
	{
		$now = dol_now();

		require_once DOL_DOCUMENT_ROOT.'/product/stock/class/mouvementstock.class.php';
		$error = 0;

		// Clean parameters
		$this->tracking_number = dol_sanitizeFileName((string) $this->tracking_number);
		$this->tracking_number = preg_replace('/\s+/', '', $this->tracking_number);

		if (empty($this->fk_project)) {
			$this->fk_project = 0;
		}
		if (empty($this->date_creation)) {
			$this->date_creation = $now;
		}
		if (empty($this->date_shipping) && !empty($this->date_expedition)) {
			$this->date_shipping = $this->date_expedition;
		}
		$this->entity = setEntity($this);

		$this->user = $user;

		$this->db->begin();

		$sql = "INSERT INTO ".MAIN_DB_PREFIX."expedition (";
		$sql .= "ref";
		$sql .= ", entity";
		$sql .= ", ref_customer";
		$sql .= ", ref_ext";
		$sql .= ", date_creation";
		$sql .= ", fk_user_author";
		$sql .= ", date_expedition";
		$sql .= ", date_delivery";
		$sql .= ", fk_soc";
		$sql .= ", fk_projet";
		$sql .= ", fk_address";
		$sql .= ", fk_shipping_method";
		$sql .= ", tracking_number";
		$sql .= ", weight";
		$sql .= ", size";
		$sql .= ", width";
		$sql .= ", height";
		$sql .= ", weight_units";
		$sql .= ", size_units";
		$sql .= ", note_private";
		$sql .= ", note_public";
		$sql .= ", model_pdf";
		$sql .= ", fk_incoterms, location_incoterms";
		$sql .= ", signed_status";
		$sql .= ", billed";
		$sql .= ") VALUES (";
		$sql .= "'(PROV)'";
		$sql .= ", ".((int) $this->entity);
		$sql .= ", ".($this->ref_customer ? "'".$this->db->escape($this->ref_customer)."'" : "null");
		$sql .= ", ".($this->ref_ext ? "'".$this->db->escape($this->ref_ext)."'" : "null");
		$sql .= ", '".$this->db->idate($this->date_creation)."'";
		$sql .= ", ".((int) $user->id);
		$sql .= ", ".($this->date_shipping > 0 ? "'".$this->db->idate($this->date_shipping)."'" : "null");
		$sql .= ", ".($this->date_delivery > 0 ? "'".$this->db->idate($this->date_delivery)."'" : "null");
		$sql .= ", ".($this->socid > 0 ? ((int) $this->socid) : "null");
		$sql .= ", ".($this->fk_project > 0 ? ((int) $this->fk_project) : "null");
		$sql .= ", ".($this->fk_delivery_address > 0 ? ((int) $this->fk_delivery_address) : "null");
		$sql .= ", ".($this->shipping_method_id > 0 ? ((int) $this->shipping_method_id) : "null");
		$sql .= ", '".$this->db->escape($this->tracking_number)."'";
		$sql .= ", ".(is_numeric($this->weight) ? (float) $this->weight : 'NULL');
		$sql .= ", ".(is_numeric($this->sizeS) ? (float) $this->sizeS : 'NULL'); // TODO Should use this->trueDepth
		$sql .= ", ".(is_numeric($this->sizeW) ? (float) $this->sizeW : 'NULL'); // TODO Should use this->trueWidth
		$sql .= ", ".(is_numeric($this->sizeH) ? (float) $this->sizeH : 'NULL'); // TODO Should use this->trueHeight
		$sql .= ", ".($this->weight_units != '' ? (int) $this->weight_units : 'NULL');
		$sql .= ", ".($this->size_units != '' ? (int) $this->size_units : 'NULL');
		$sql .= ", ".(!empty($this->note_private) ? "'".$this->db->escape($this->note_private)."'" : "null");
		$sql .= ", ".(!empty($this->note_public) ? "'".$this->db->escape($this->note_public)."'" : "null");
		$sql .= ", ".(!empty($this->model_pdf) ? "'".$this->db->escape($this->model_pdf)."'" : "null");
		$sql .= ", ".((int) $this->fk_incoterms);
		$sql .= ", '".$this->db->escape($this->location_incoterms)."'";
		$sql .= ", ".((int) $this->signed_status);
		$sql .= ", ".((int) $this->billed);
		$sql .= ")";

		dol_syslog(get_class($this)."::create", LOG_DEBUG);
		$resql = $this->db->query($sql);
		if ($resql) {
			$this->id = $this->db->last_insert_id(MAIN_DB_PREFIX."expedition");

			// update ref
			$initialref = '(PROV'.$this->id.')';
			if (!empty($this->ref)) {
				$initialref = $this->ref;
			}

			$sql = "UPDATE ".MAIN_DB_PREFIX."expedition";
			$sql .= " SET ref = '".$this->db->escape($initialref)."'";
			$sql .= " WHERE rowid = ".((int) $this->id);

			dol_syslog(get_class($this)."::create", LOG_DEBUG);
			if ($this->db->query($sql)) {
				$this->ref = $initialref;
				// Insert of lines
				$num = count($this->lines);
				$kits_list = array();
				if (getDolGlobalInt('PRODUIT_SOUSPRODUITS')) {
					for ($i = 0; $i < $num; $i++) {
						$objectsrc = new OrderLine($this->db);
						$objectsrc->fetch($this->lines[$i]->origin_line_id);
						if ($this->lines[$i]->product_type == "9" && $objectsrc->special_code == SUBTOTALS_SPECIAL_CODE) {
							if ($this->create_line($this->lines[$i]->entrepot_id, $this->lines[$i]->origin_line_id, $this->lines[$i]->qty, $this->lines[$i]->rang, $this->lines[$i]->array_options) <= 0) {
								$error++;
							}
							continue;
						}
						if (empty($this->lines[$i]->product_type) || getDolGlobalString('STOCK_SUPPORTS_SERVICES') || getDolGlobalString('SHIPMENT_SUPPORTS_SERVICES')) {
							// virtual products
							$line = $this->lines[$i];
							if ($line->fk_product > 0) {
								// We group kit lines by the fulfilled order line (fk_elementdet) and not by product id: when a same kit product
								// is present on several distinct order lines, each order line must keep its own shipment line so the ordered
								// qty stays consistent with the shipped qty (grouping by product would sum the shipped qty of all lines while
								// keeping the ordered qty of a single line, resulting in a wrong/negative remaining qty to ship). Several
								// warehouse pickings of the same order line still share the same fk_elementdet and are grouped together.
								if (!isset($kits_list[$line->fk_elementdet])) {
									if (!is_object($line->product)) {
										$line_product = new Product($this->db);
										$result = $line_product->fetch($line->fk_product, '', '', '', 1, 1, 1);
										if ($result <= 0) {
											$error++;
										}
									} else {
										$line_product = $line->product;
									}

									// get all children of virtual product
									$line_product->get_sousproduits_arbo();
									$prods_arbo = $line_product->get_arbo_each_prod($line->qty);
									if (count($prods_arbo) > 0) {
										$kits_list[$line->fk_elementdet] = array(
											'arbo' => $prods_arbo,
											'total_qty' => $line->qty,
										);
									}
								} else {
									$kits_list[$line->fk_elementdet]['total_qty'] += $line->qty;
								}
							}
						}
					}
				}
				$kits_id_cached = array();
				$sub_kits_id_cached = array();
				$sub_parents_cached = array();
				for ($i = 0; $i < $num; $i++) {
					$line = $this->lines[$i];
					if (empty($line->product_type) || getDolGlobalString('STOCK_SUPPORTS_SERVICES') || getDolGlobalString('SHIPMENT_SUPPORTS_SERVICES')) {
						$line_id = 0;
						if (!isset($kits_id_cached[$line->fk_elementdet])) {
							if (!isset($line->detail_batch) || (isset($kits_list[$line->fk_elementdet]) && !getDolGlobalInt('PRODUIT_SOUSPRODUITS_ALSO_ENABLE_PARENT_STOCK_MOVE'))) {    // no batch management or is kit
								$qty = isset($kits_list[$line->fk_elementdet]) ? $kits_list[$line->fk_elementdet]['total_qty'] : $line->qty;
								$warehouse_id = (isset($kits_list[$line->fk_elementdet]) && !getDolGlobalInt('PRODUIT_SOUSPRODUITS_ALSO_ENABLE_PARENT_STOCK_MOVE')) ? 0 : $line->entrepot_id;
								$line_id = $this->create_line($warehouse_id, $line->origin_line_id, $qty, $line->rang, $line->array_options, 0, $line->fk_product);
								if ($line_id <= 0) {
									$error++;
								}
								if (isset($kits_list[$line->fk_elementdet])) {
									$kits_id_cached[$line->fk_elementdet] = $line_id;
								}
							} else {    // with batch management
								if ($this->create_line_batch($line, $line->array_options) <= 0) {
									$error++;
								}
							}
						} else {
							$line_id = $kits_id_cached[$line->fk_elementdet];
						}

						// virtual products
						if (isset($kits_list[$line->fk_elementdet]) && !getDolGlobalInt('PRODUIT_SOUSPRODUITS_ALSO_ENABLE_PARENT_STOCK_MOVE')) {
							$prods_arbo = $kits_list[$line->fk_elementdet]['arbo'];

							// get all children of virtual product
							$parent_line_id = $line_id; // parent line created
							$level_last = 1;
							$product_child_id = 0;
							foreach ($prods_arbo as $index => $product_child_arr) {
								// 'id' => Id product
								// 'id_parent' => Id parent product
								// 'ref' => Ref product
								// 'nb' => Nb of units that compose parent product
								// 'nb_total' => // Nb of units for all nb of product
								// 'stock' => Stock
								// 'stock_alert' => Stock alert
								// 'label' => Label
								// 'fullpath' => // Full path label
								// 'type' =>
								// 'desiredstock' => Desired stock
								// 'level' => Level
								// 'incdec' => Need to be incremented or decremented
								// 'entity' => Entity
								$product_child_level = (int) $product_child_arr['level'];
								$product_child_incdec = !empty($product_child_arr['incdec']);

								// detect new level
								if ($product_child_level != $level_last) {
									$parent_line_id = $line_id; // last line id
									$parent_product_id = $product_child_id; // last line id
									if (isset($sub_parents_cached[$line->fk_elementdet][$parent_product_id])) {
										$parent_line_id = $sub_parents_cached[$line->fk_elementdet][$parent_product_id];
									} else {
										$sub_parents_cached[$line->fk_elementdet][$parent_product_id] = $parent_line_id;
									}
								}

								// determine if it's a kit : check next level
								$is_kit = false;
								$next_level = $product_child_level;
								$next_index = $index + 1;
								if (isset($prods_arbo[$next_index])) {
									$next_level = (int) $prods_arbo[$next_index]['level'];
								}
								if ($next_level > $product_child_level) {
									$is_kit = true;
								}

								// determine quantity of sub-product
								$product_child_id = (int) $product_child_arr['id'];
								$product_child_qty = (float) $product_child_arr['nb_total']; // by default
								$warehouse_id = $line->entrepot_id; // by default
								if ($is_kit || !$product_child_incdec) {
									if (!$product_child_incdec) {
										$product_child_qty = 0;
									}
									$warehouse_id = 0; // no warehouse used for a kit or if stock is not managed (empty incdec)
								}

								// create line for a child of virtual product
								if (!isset($sub_kits_id_cached[$line->fk_elementdet][$product_child_id]) || $warehouse_id > 0) {
									$line_id = $this->create_line($warehouse_id, ($parent_line_id ? 0 : $line->origin_line_id), $product_child_qty, $line->rang, $line->array_options, $parent_line_id, $product_child_id);
									if ($line_id <= 0) {
										$error++;
										dol_syslog(__METHOD__ . ' : ' . $this->errorsToString(), LOG_ERR);
										break;
									}

									// if kit or not manage stock (empty incdec)
									if (empty($warehouse_id)) {
										$sub_kits_id_cached[$line->fk_elementdet][$product_child_id] = $line_id;
									}
								}

								$level_last = $product_child_level;
							}
						}
					}
				}

				if (!$error && $this->id && $this->origin_id) {
					$ret = $this->add_object_linked();
					if (!$ret) {
						$error++;
					}
				}

				if (!$error && $this->id && getDolGlobalInt('SHIPPING_USE_ITS_OWN_CONTACTS') && getDolGlobalString('MAIN_PROPAGATE_CONTACTS_FROM_ORIGIN') && !empty($this->origin_type) && !empty($this->origin_id)) {   // Get contact from origin object
					$originforcontact = $this->origin_type;
					$originidforcontact = $this->origin_id;

					$sqlcontact = "SELECT ctc.code, ctc.source, ec.fk_socpeople FROM ".MAIN_DB_PREFIX."element_contact as ec, ".MAIN_DB_PREFIX."c_type_contact as ctc";
					$sqlcontact .= " WHERE element_id = ".((int) $originidforcontact)." AND ec.fk_c_type_contact = ctc.rowid AND ctc.element = '".$this->db->escape($originforcontact)."'";

					$resqlcontact = $this->db->query($sqlcontact);
					if ($resqlcontact) {
						while ($objcontact = $this->db->fetch_object($resqlcontact)) {
							$this->add_contact($objcontact->fk_socpeople, $objcontact->code, $objcontact->source); // May failed because of duplicate key or because code of contact type does not exists for new object
						}
					} else {
						dol_print_error($this->db);
					}
				}

				// Actions on extra fields
				if (!$error) {
					$result = $this->insertExtraFields();
					if ($result < 0) {
						$error++;
					}
				}

				if (!$error && !$notrigger) {
					// Call trigger
					$result = $this->call_trigger('SHIPPING_CREATE', $user);
					if ($result < 0) {
						$error++;
					}
					// End call triggers

					if (!$error) {
						$this->db->commit();
						return $this->id;
					} else {
						foreach ($this->errors as $errmsg) {
							dol_syslog(get_class($this)."::create ".$errmsg, LOG_ERR);
							$this->error .= ($this->error ? ', '.$errmsg : $errmsg);
						}
						$this->db->rollback();
						return -1 * $error;
					}
				} else {
					$error++;
					$this->db->rollback();
					return -3;
				}
			} else {
				$error++;
				$this->error = $this->db->lasterror()." - sql=$sql";
				$this->db->rollback();
				return -2;
			}
		} else {
			$error++;
			$this->error = $this->db->error()." - sql=$sql";
			$this->db->rollback();
			return -1;
		}
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 * Create a expedition line
	 *
	 * @param 	int		$entrepot_id		Id of warehouse
	 * @param 	int		$origin_line_id		Id of source line
	 * @param 	float	$qty				Quantity
	 * @param 	int		$rang				Rang
	 * @param	array<string,mixed>	$array_options		extrafields array
	 * @param 	int		$parent_line_id		Id of parent line for virtual products
	 * @param 	int		$product_id			Id of product (child of virtual product)
	 * @return	int							Return integer <0 if KO, line_id if OK
	 */
	public function create_line($entrepot_id, $origin_line_id, $qty, $rang = 0, $array_options = [], $parent_line_id = 0, $product_id = 0)
	{
		//phpcs:enable
		global $user;

		$expeditionline = new ExpeditionLigne($this->db);
		$expeditionline->fk_expedition = $this->id;
		$expeditionline->entrepot_id = $entrepot_id;
		$expeditionline->fk_elementdet = $origin_line_id;
		$expeditionline->element_type = $this->origin;
		$expeditionline->fk_parent = $parent_line_id;
		$expeditionline->fk_product = $product_id;
		$expeditionline->qty = $qty;
		$expeditionline->rang = $rang;
		$expeditionline->array_options = $array_options;

		if (!($expeditionline->fk_product > 0)) {
			$order_line = new OrderLine($this->db);
			$order_line->fetch($expeditionline->fk_elementdet);
			$expeditionline->fk_product = $order_line->fk_product;
		}

		if (($lineId = $expeditionline->insert($user)) < 0) {
			// insert() reports through errors[], so copying the singular error only lost the message
			$this->setErrorsFromObject($expeditionline);
		}
		return $lineId;
	}


	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 * Create the detail of the expedition line. Create 1 record into expeditiondet for each warehouse and n record for each lot in this warehouse into expeditiondet_batch.
	 *
	 * @param 	ExpeditionLigne		$line_ext			Object with full information of line. $line_ext->detail_batch must be an array of ExpeditionLineBatch
	 * @param	array<string,mixed>		$array_options		extrafields array
	 * @return	int								Return integer <0 if KO, >0 if OK
	 */
	public function create_line_batch($line_ext, $array_options = [])
	{
		// phpcs:enable
		$error = 0;
		$stockLocationQty = array(); // associated array with batch qty in stock location

		$tab = $line_ext->detail_batch;
		// create stockLocation Qty array
		foreach ($tab as $detbatch) {
			if (!empty($detbatch->fk_warehouse)) {
				if (empty($stockLocationQty[$detbatch->fk_warehouse])) {
					$stockLocationQty[$detbatch->fk_warehouse] = 0;
				}
				$stockLocationQty[$detbatch->fk_warehouse] += $detbatch->qty;
			}
		}
		// create shipment lines
		foreach ($stockLocationQty as $stockLocation => $qty) {
			$line_id = $this->create_line($stockLocation, $line_ext->origin_line_id, $qty, $line_ext->rang, $array_options);
			if ($line_id < 0) {
				$error++;
			} else {
				// create shipment batch lines for stockLocation
				foreach ($tab as $detbatch) {
					if ($detbatch->fk_warehouse == $stockLocation) {
						if (!($detbatch->create($line_id) > 0)) {		// Create an ExpeditionLineBatch
							$this->errors = $detbatch->errors;
							$error++;
						}
					}
				}
			}
		}

		if (!$error) {
			return 1;
		} else {
			return -1;
		}
	}

	/**
	 *	Get object and lines from database
	 *
	 *	@param	int		$id       	Id of object to load
	 * 	@param	string	$ref		Ref of object
	 * 	@param	string	$ref_ext	External reference of object
	 * 	@param	string	$notused	Internal reference of other object
	 *	@return int			        >0 if OK, 0 if not found, <0 if KO
	 */
	public function fetch($id, $ref = '', $ref_ext = '', $notused = '')
	{
		global $conf;

		// Check parameters
		if (empty($id) && empty($ref) && empty($ref_ext)) {
			return -1;
		}

		$sql = "SELECT e.rowid, e.entity, e.ref, e.fk_soc as socid, e.date_creation, e.ref_customer, e.ref_ext, e.fk_user_author, e.fk_statut, e.signed_status, e.fk_projet as fk_project, e.billed";
		$sql .= ", e.date_valid, e.fk_user_valid";
		$sql .= ", e.weight, e.weight_units, e.size, e.size_units, e.width, e.height";
		$sql .= ", e.date_expedition as date_expedition, e.model_pdf, e.fk_address, e.date_delivery";
		$sql .= ", e.fk_shipping_method, e.tracking_number";
		$sql .= ", e.note_private, e.note_public";
		$sql .= ', e.fk_incoterms, e.location_incoterms';
		$sql .= ', e.signed_status';
		$sql .= ', i.libelle as label_incoterms';
		$sql .= ', s.libelle as shipping_method';
		$sql .= ", el.fk_source as origin_id, el.sourcetype as origin_type";
		$sql .= " FROM ".MAIN_DB_PREFIX."expedition as e";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."element_element as el ON el.fk_target = e.rowid AND el.targettype = '".$this->db->escape($this->element)."' AND el.sourcetype = 'commande'";
		$sql .= ' LEFT JOIN '.MAIN_DB_PREFIX.'c_incoterms as i ON e.fk_incoterms = i.rowid';
		$sql .= ' LEFT JOIN '.MAIN_DB_PREFIX.'c_shipment_mode as s ON e.fk_shipping_method = s.rowid';
		$sql .= " WHERE e.entity IN (".getEntity('expedition').")";
		if ($id) {
			$sql .= " AND e.rowid = ".((int) $id);
		}
		if ($ref) {
			$sql .= " AND e.ref='".$this->db->escape($ref)."'";
		}
		if ($ref_ext) {
			$sql .= " AND e.ref_ext='".$this->db->escape($ref_ext)."'";
		}

		dol_syslog(get_class($this)."::fetch", LOG_DEBUG);
		$result = $this->db->query($sql);
		if ($result) {
			if ($this->db->num_rows($result)) {
				$obj = $this->db->fetch_object($result);

				$this->id 					= (int) $obj->rowid;
				$this->entity 				= $obj->entity;
				$this->ref 					= $obj->ref;
				$this->socid 				= $obj->socid;
				$this->ref_customer 		= $obj->ref_customer;
				$this->ref_ext 				= $obj->ref_ext;
				$this->status               = $obj->fk_statut;
				$this->statut               = $this->status; // Deprecated
				$this->signed_status		= $obj->signed_status;
				$this->user_author_id       = $obj->fk_user_author;
				$this->fk_user_author       = $obj->fk_user_author;
				$this->user_creation_id 	= $obj->fk_user_author;
				$this->fk_user_valid        = $obj->fk_user_valid;
				$this->date_creation        = $this->db->jdate($obj->date_creation);
				$this->date_valid 			= $this->db->jdate($obj->date_valid);
				$this->date                 = $this->db->jdate($obj->date_expedition); // TODO deprecated
				$this->date_expedition      = $this->db->jdate($obj->date_expedition); // TODO deprecated
				$this->date_shipping        = $this->db->jdate($obj->date_expedition); // Date real
				$this->date_delivery        = $this->db->jdate($obj->date_delivery); // Date planned
				$this->fk_delivery_address  = $obj->fk_address;
				$this->model_pdf            = $obj->model_pdf;
				$this->shipping_method_id   = $obj->fk_shipping_method;
				$this->shipping_method 		= $obj->shipping_method;
				$this->tracking_number      = $obj->tracking_number;
				$this->origin               = ($obj->origin_type ? $obj->origin_type : 'commande'); // For compatibility
				$this->origin_type          = ($obj->origin_type ? $obj->origin_type : 'commande');
				$this->origin_id            = $obj->origin_id;
				$this->billed               = $obj->billed;
				$this->fk_project 			= $obj->fk_project;
				$this->signed_status        = $obj->signed_status;
				$this->trueWeight           = $obj->weight;
				$this->weight_units         = $obj->weight_units;

				$this->trueWidth            = $obj->width;
				$this->width_units          = $obj->size_units;
				$this->trueHeight           = $obj->height;
				$this->height_units         = $obj->size_units;
				$this->trueDepth            = $obj->size;
				$this->depth_units          = $obj->size_units;

				$this->note_public          = $obj->note_public;
				$this->note_private         = $obj->note_private;

				// A denormalized value
				$this->trueSize             = $obj->size."x".$obj->width."x".$obj->height;
				$this->size_units           = $obj->size_units;

				//Incoterms
				$this->fk_incoterms         = $obj->fk_incoterms;
				$this->location_incoterms   = $obj->location_incoterms;
				$this->label_incoterms      = $obj->label_incoterms;

				$this->db->free($result);

				// Tracking url
				$this->getUrlTrackingStatus($obj->tracking_number);

				// Thirdparty
				$result = $this->fetch_thirdparty(); // TODO Remove this

				// Retrieve extrafields
				$this->fetch_optionals();

				// Fix Get multicurrency param for transmitted
				if (isModEnabled('multicurrency')) {
					if (!empty($this->multicurrency_code)) {
						$this->multicurrency_code = $this->thirdparty->multicurrency_code;
					}
					if (getDolGlobalString('MULTICURRENCY_USE_ORIGIN_TX') && !empty($this->thirdparty->multicurrency_tx)) {
						$this->multicurrency_tx = $this->thirdparty->multicurrency_tx;
					}
				}

				/*
				 * Lines
				 */
				if (empty($obj->origin_id)) {
					$result = $this->fetch_lines_free();
				} else {
					$result = $this->fetch_lines();
				}
				if ($result < 0) {
					return -3;
				}

				return 1;
			} else {
				dol_syslog(get_class($this).'::Fetch no expedition found', LOG_ERR);
				$this->error = 'Shipment with id '.$id.' not found';
				return 0;
			}
		} else {
			$this->error = $this->db->error();
			return -1;
		}
	}

	/**
	 *  Validate object and update stock if option enabled
	 *
	 *  @param      User		$user       Object user that validate
	 *  @param		int			$notrigger	1=Does not execute triggers, 0= execute triggers
	 *  @return     int						Return integer <0 if OK, >0 if KO
	 */
	public function valid($user, $notrigger = 0)
	{
		global $conf;

		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

		dol_syslog(get_class($this)."::valid");

		// Protection
		if ($this->status) {
			dol_syslog(get_class($this)."::valid not in draft status", LOG_WARNING);
			return 0;
		}

		if (!isset($this->socid)) {
			dol_syslog(get_class($this)."::can't valid socid not set", LOG_WARNING);
			return 0;
		}

		if (!((!getDolGlobalString('MAIN_USE_ADVANCED_PERMS') && $user->hasRight('expedition', 'creer'))
		|| (getDolGlobalString('MAIN_USE_ADVANCED_PERMS') && $user->hasRight('expedition', 'shipping_advance', 'validate')))) {
			$this->error = 'Permission denied';
			dol_syslog(get_class($this)."::valid ".$this->error, LOG_ERR);
			return -1;
		}

		$this->db->begin();

		$error = 0;

		// Define new ref
		$soc = new Societe($this->db);
		$soc->fetch($this->socid);

		// Class of company linked to order
		$result = $soc->setAsCustomer();

		// Define new ref
		if (preg_match('/^[\(]?PROV/i', $this->ref) || empty($this->ref)) { // empty should not happened, but when it occurs, the test save life
			$numref = $this->getNextNumRef($soc);
		} elseif (!empty($this->ref)) {
			$numref = (string) $this->ref;
		} else {
			$numref = "EXP".$this->id;
		}
		$this->newref = dol_sanitizeFileName($numref);

		$now = dol_now();

		// Validate
		$sql = "UPDATE ".MAIN_DB_PREFIX."expedition SET";
		$sql .= " ref = '".$this->db->escape($numref)."'";
		$sql .= ", fk_statut = 1";
		$sql .= ", date_valid = '".$this->db->idate($now)."'";
		$sql .= ", fk_user_valid = ".((int) $user->id);
		$sql .= " WHERE rowid = ".((int) $this->id);

		dol_syslog(get_class($this)."::valid update expedition", LOG_DEBUG);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			$error++;
		}

		// If stock increment is done on sending (recommended choice)
		if (!$error && isModEnabled('stock') && getDolGlobalString('STOCK_CALCULATE_ON_SHIPMENT')) {
			$result = $this->manageStockMvtOnEvt($user, "ShipmentValidatedInDolibarr");
			if ($result < 0) {
				$error++;
			}
		}

		// Change status of order to "shipment in process"
		if (!$error && $this->origin_id > 0) {
			$origintype = ($this->origin_type ? $this->origin_type : $this->origin);
			if ($origintype == 'order') {
				$origintype = 'commande';	// Like into add_object_linked()
			}
			if ($origintype == 'commande') {
				// Because when the trigger is fired the object is a shipping and not the real target object, so we add a prefix like SHIPPING_ to avoid confusion
				$triggerKey = 'SHIPPING_ORDER_SHIPMENTONPROCESS';

				// TODO : load the origin object to trigger the right setStatus according to origin object
				$ret = $this->setStatut(Commande::STATUS_SHIPMENTONPROCESS, $this->origin_id, $origintype, $triggerKey);
				if (!$ret) {
					$error++;
				}
			}
		}

		if (!$error && !$notrigger) {
			// Call trigger
			$result = $this->call_trigger('SHIPPING_VALIDATE', $user);
			if ($result < 0) {
				$error++;
			}
			// End call triggers
		}

		if (!$error) {
			$this->oldref = $this->ref;

			// Rename directory if dir was a temporary ref
			if (preg_match('/^[\(]?PROV/i', $this->ref)) {
				// Now we rename also files into index
				$sql = 'UPDATE '.MAIN_DB_PREFIX."ecm_files set filename = CONCAT('".$this->db->escape($this->newref)."', SUBSTR(filename, ".(strlen($this->ref) + 1).")), filepath = 'expedition/sending/".$this->db->escape($this->newref)."'";
				$sql .= " WHERE filename LIKE '".$this->db->escape($this->ref)."%' AND filepath = 'expedition/sending/".$this->db->escape($this->ref)."' and entity = ".((int) $conf->entity);
				$resql = $this->db->query($sql);
				if (!$resql) {
					$error++;
					$this->error = $this->db->lasterror();
				}
				$sql = 'UPDATE '.MAIN_DB_PREFIX."ecm_files set filepath = 'expedition/sending/".$this->db->escape($this->newref)."'";
				$sql .= " WHERE filepath = 'expedition/sending/".$this->db->escape($this->ref)."' and entity = ".((int) $conf->entity);
				$resql = $this->db->query($sql);
				if (!$resql) {
					$error++;
					$this->error = $this->db->lasterror();
				}

				// We rename directory ($this->ref = old ref, $num = new ref) in order not to lose the attachments
				$oldref = dol_sanitizeFileName($this->ref);
				$newref = dol_sanitizeFileName($numref);
				$dirsource = $conf->expedition->dir_output.'/sending/'.$oldref;
				$dirdest = $conf->expedition->dir_output.'/sending/'.$newref;
				if (!$error && file_exists($dirsource)) {
					dol_syslog(get_class($this)."::valid rename dir ".$dirsource." into ".$dirdest);

					if (@rename($dirsource, $dirdest)) {
						dol_syslog("Rename ok");
						// Rename docs starting with $oldref with $newref
						$listoffiles = dol_dir_list($conf->expedition->dir_output.'/sending/'.$newref, 'files', 1, '^'.preg_quote($oldref, '/'));
						foreach ($listoffiles as $fileentry) {
							$dirsource = $fileentry['name'];
							$dirdest = preg_replace('/^'.preg_quote($oldref, '/').'/', $newref, $dirsource);
							$dirsource = $fileentry['path'].'/'.$dirsource;
							$dirdest = $fileentry['path'].'/'.$dirdest;
							@rename($dirsource, $dirdest);
						}
					}
				}
			}
		}

		// Set new ref and current status
		if (!$error) {
			$this->ref = $numref;
			$this->statut = self::STATUS_VALIDATED;
			$this->status = self::STATUS_VALIDATED;
		}

		if (!$error) {
			$this->db->commit();
			return 1;
		} else {
			$this->db->rollback();
			return -1 * $error;
		}
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 * Override to keep every expeditiondet row that belongs to the displayed line in sync when drag & drop reorders rows.
	 *
	 * @param int[] $rows Array of row ids received from ajax
	 * @return void
	 */
	public function line_ajaxorder($rows)
	{
		if (empty($rows) || !is_array($rows)) {
			return;
		}

		$rowToOrigin = array();
		$originToRows = array();

		$sql = "SELECT rowid, fk_elementdet";
		$sql .= " FROM ".$this->db->prefix()."expeditiondet";
		$sql .= " WHERE fk_expedition = ".((int) $this->id);
		$sql .= " ORDER BY rang ASC, rowid ASC";

		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$rowid = (int) $obj->rowid;
				$originLine = (int) $obj->fk_elementdet;
				$rowToOrigin[$rowid] = $originLine;

				if (!isset($originToRows[$originLine])) {
					$originToRows[$originLine] = array();
				}
				$originToRows[$originLine][] = $rowid;
			}
			$this->db->free($resql);
		} else {
			parent::line_ajaxorder($rows);
			return;
		}

		$processedOrigins = array();
		$position = 1;

		foreach ($rows as $rowid) {
			$rowid = (int) $rowid;
			if (empty($rowid)) {
				continue;
			}

			$originLine = isset($rowToOrigin[$rowid]) ? $rowToOrigin[$rowid] : 0;
			if ($originLine > 0 && !empty($processedOrigins[$originLine])) {
				continue;
			}

			$rowidsToUpdate = array($rowid);
			if ($originLine > 0 && !empty($originToRows[$originLine])) {
				$rowidsToUpdate = $originToRows[$originLine];
				$processedOrigins[$originLine] = 1;
			}

			foreach ($rowidsToUpdate as $childRowId) {
				$this->updateRangOfLine($childRowId, $position);
				$position++;
			}
		}
	}
	// phpcs:enable

	// phpcs:disable
	/**
	 *	Create a delivery receipt from a shipment
	 *
	 *	@param	User	$user       User
	 *  @return int  				Return integer <0 if KO, >=0 if OK
	 */
	public function create_delivery($user)
	{
		// phpcs:enable
		if (getDolGlobalInt('MAIN_SUBMODULE_DELIVERY')) {
			if ($this->status == self::STATUS_VALIDATED || $this->status == self::STATUS_CLOSED) {
				// Expedition validated
				include_once DOL_DOCUMENT_ROOT.'/delivery/class/delivery.class.php';
				$delivery = new Delivery($this->db);
				$result = $delivery->create_from_sending($user, $this->id);
				if ($result <= 0) {
					$this->setErrorsFromObject($delivery);
				}
				return $result;
			}
		}

		return 0;
	}

	/**
	 * Check stock constraints for a shipment line.
	 *
	 * @param	int			$fk_product				Id of product
	 * @param	int|string	$fk_entrepot			Id of warehouse
	 * @param	float		$qty					Quantity
	 * @param	int|null	$product_type			Product type, null to fetch it from product
	 * @param	bool		$forbid_batch_product	True to reject products managed by lot/serial
	 * @param	bool		$allowEmptyWarehouse	True for a line with no origin order line, where an empty warehouse means no stock movement
	 * @return	int									Return integer <0 if KO, >0 if OK
	 */
	private function checkLineStockRequirements($fk_product, $fk_entrepot, $qty, $product_type = null, $forbid_batch_product = false, $allowEmptyWarehouse = false)
	{
		global $langs;

		if (!($fk_product > 0)) {
			return 1;
		}

		$warehouseId = (int) $fk_entrepot;

		if (!isModEnabled('stock') && !($forbid_batch_product && isModEnabled('productbatch'))) {
			return 1;
		}

		require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';

		$product = new Product($this->db);
		$result = $product->fetch($fk_product);
		if ($result <= 0) {
			$this->setErrorsFromObject($product);
			return -1;
		}

		if ($product_type === null) {
			$product_type = $product->type;
		}

		if ($forbid_batch_product && isModEnabled('productbatch') && $product->hasbatch()) {
			$langs->load('errors');
			$this->error = $langs->trans('ErrorTryToMakeMoveOnProductRequiringBatchData', $product->ref);
			$this->errorhidden = 'ErrorTryToMakeMoveOnProductRequiringBatchData';
			return -4;
		}

		if (!isModEnabled('stock')) {
			return 1;
		}

		// An order-independent line may deliberately carry NO warehouse: a sample,
		// goods sent out for servicing, or a delivery note issued for e-reporting
		// with no stock effect. Empty warehouse = no stock movement, as merged for
		// receptions in #39293. Order-based lines keep the requirement.
		if (!$allowEmptyWarehouse && !empty($qty) && !($warehouseId > 0) && !getDolGlobalString('STOCK_WAREHOUSE_NOT_REQUIRED_FOR_SHIPMENTS') && !(getDolGlobalString('SHIPMENT_SUPPORTS_SERVICES') && $product_type == Product::TYPE_SERVICE) && $product->stockable_product == Product::ENABLED_STOCK) {
			$langs->load("errors");
			$this->error = $langs->trans("ErrorWarehouseRequiredIntoShipmentLine");
			return -1;
		}

		// No warehouse, by intent: there is nothing to check stock against.
		if ($allowEmptyWarehouse && !($warehouseId > 0)) {
			return 1;
		}

		if (getDolGlobalString('STOCK_MUST_BE_ENOUGH_FOR_SHIPMENT') && ($qty > 0 || !getDolGlobalString('SHIPMENT_GETS_ALL_ORDER_PRODUCTS'))) {
			$productChildrenNb = 0;
			if (getDolGlobalInt('PRODUIT_SOUSPRODUITS')) {
				$productChildrenNb = $product->hasFatherOrChild(1);
			}
			if ($productChildrenNb > 0) {
				$product_stock = null;
				$product->loadStockForVirtualProduct('warehouseopen', $qty);
				if ($warehouseId > 0) {
					if (isset($product->stock_warehouse[$warehouseId])) {
						$product_stock = $product->stock_warehouse[$warehouseId]->real;
					}
				} else {
					foreach ($product->stock_warehouse as $componentStockWarehouse) {
						if ($product_stock === null) {
							$product_stock = $componentStockWarehouse->real;
						} else {
							$product_stock = min($product_stock, $componentStockWarehouse->real);
						}
					}
				}
				if ($product_stock === null) {
					$product_stock = 0;
				}
			} else {
				// Check must be done for stock of product into warehouse if $fk_entrepot defined
				if ($warehouseId > 0) {
					$result = $product->load_stock('warehouseopen');
					if ($result < 0) {
						$this->setErrorsFromObject($product);
						return -1;
					}
					$product_stock = empty($product->stock_warehouse[$warehouseId]) ? 0 : $product->stock_warehouse[$warehouseId]->real;
				} else {
					$product_stock = $product->stock_reel;
				}
			}

			if ($product->type == Product::TYPE_PRODUCT || getDolGlobalString('STOCK_SUPPORTS_SERVICES')) {
				$isavirtualproduct = ($productChildrenNb > 0);
				// The product is qualified for a check of quantity (must be enough in stock to be added into shipment).
				if (
					!$isavirtualproduct
					|| !getDolGlobalInt('PRODUIT_SOUSPRODUITS')
					|| ($isavirtualproduct && !getDolGlobalInt('STOCK_EXCLUDE_VIRTUAL_PRODUCTS'))
				) {
					// If STOCK_EXCLUDE_VIRTUAL_PRODUCTS is set, we do not manage stock for kits/virtual products.
					if ($product->stockable_product == Product::ENABLED_STOCK && $product_stock < $qty) {
						$langs->load("errors");
						$this->error = $langs->trans('ErrorStockIsNotEnoughToAddProductOnShipment', $product->ref);
						$this->errorhidden = 'ErrorStockIsNotEnoughToAddProductOnShipment';

						return -3;
					}
				}
			}
		}

		return 1;
	}

	/**
	 * Add an expedition line.
	 * If STOCK_WAREHOUSE_NOT_REQUIRED_FOR_SHIPMENTS is set, you can add a shipment line, with no stock source defined
	 * If STOCK_MUST_BE_ENOUGH_FOR_SHIPMENT is not set, you can add a shipment line, even if not enough into stock
	 * Note: For product that need a batch number, you must use addline_batch()
	 *
	 * @param 	int		$entrepot_id		Id of warehouse
	 * @param 	int		$id					Id of source line (order line)
	 * @param 	float	$qty				Quantity
	 * @param	array<string,mixed>	$array_options		extrafields array
	 * @param 	int		$fk_product			Id of product
	 * @param 	int		$fk_parent			Id of parent line
	 * @return	int							Return integer <0 if KO, >0 if OK
	 */
	public function addline($entrepot_id, $id, $qty, $array_options = [], $fk_product = 0, $fk_parent = 0)
	{
		global $langs;

		$num = count($this->lines);
		$line = new ExpeditionLigne($this->db);

		$line->entrepot_id = $entrepot_id;
		$line->origin_line_id = $id;
		$line->fk_elementdet = $id;
		$line->element_type = 'order';
		$line->fk_parent = $fk_parent;
		$line->fk_product = $fk_product;
		$line->qty = $qty;

		$orderline = new OrderLine($this->db);
		$orderline->fetch($id);

		// Copy the rang of the order line to the expedition line
		$line->rang = $orderline->rang;
		$line->product_type = $orderline->product_type;
		if (!($line->fk_product > 0)) {
			$line->fk_product = $orderline->fk_product;
		}

		if (!empty($orderline->fk_product)) {
			$result = $this->checkLineStockRequirements((int) $orderline->fk_product, $entrepot_id, (float) $line->qty, (int) $line->product_type);
			if ($result < 0) {
				return $result;
			}
		}

		// If product need a batch number, we should not have called this function but addline_batch instead.
		// If this happen, we may have a bug in card.php page
		if (isModEnabled('productbatch') && !empty($line->fk_product) && !empty($orderline->product_tobatch)) {
			$this->error = 'ADDLINE_WAS_CALLED_INSTEAD_OF_ADDLINEBATCH '.$orderline->id.' '.$line->fk_product;	//
			return -4;
		}

		// extrafields
		if (!getDolGlobalString('MAIN_EXTRAFIELDS_DISABLED') && is_array($array_options) && count($array_options) > 0) { // For avoid conflicts if trigger used
			$line->array_options = $array_options;
		}

		$this->lines[$num] = $line;

		return 1;
	}

	/**
	 * Add a simple expedition line.
	 *
	 * @param 	float		$qty							Quantity
	 * @param 	string		$element_type					Element type
	 * @param	int			$fk_product      				Id of product
	 * @param 	int|null	$fk_unit 						Code of the unit to use.
	 * @param   int			$rang             				Position of line
	 * @param 	string		$description					Description of line product
	 * @param 	int			$fk_parent					    ID of parent line. For a hierarchy of lines.
	 * @param	array<string,mixed>		$array_options		extrafields array
	 * @param 	int|string	$fk_entrepot				Id of warehouse
	 * @return	int											Return integer <0 if KO, >0 if OK
	 */
	public function addlinefree($qty, $element_type, $fk_product, $fk_unit, $rang, $description, $fk_parent, $array_options = [], $fk_entrepot = 0)
	{
		global $mysoc, $langs, $user;

		if ($this->status == self::STATUS_DRAFT) {
			if (empty($rang)) {
				$rang = 0;
			}

			$qty = (float) price2num($qty);

			$result = $this->checkLineStockRequirements((int) $fk_product, $fk_entrepot, (float) $qty, null, true, true);
			if ($result < 0) {
				return $result;
			}

			$this->db->begin();

			// Rang to use
			$ranktouse = $rang;
			if ($ranktouse == -1) {
				$rangmax = $this->line_max($fk_parent);
				$ranktouse = $rangmax + 1;
			}

			// Insert line
			$this->line = new ExpeditionLigne($this->db);
			$this->line->fk_expedition = $this->id;
			$this->line->element_type = $element_type;
			$this->line->fk_product = $fk_product;
			$this->line->entrepot_id = (int) $fk_entrepot;
			$this->line->fk_entrepot = (int) $fk_entrepot;
			$this->line->description = $description;
			$this->line->desc = $description;
			$this->line->fk_parent = $fk_parent;
			$this->line->qty = (float) $qty;
			$this->line->fk_unit = $fk_unit;
			$this->line->rang = $ranktouse;

			if (is_array($array_options) && count($array_options) > 0) {
				$this->line->array_options = $array_options;
			}

			$result = $this->line->insert($user);
			if ($result > 0) {
				if (!isset($this->context['createfromclone'])) {
					if (!empty($fk_parent)) {
						$this->line_order(true, 'DESC');
					} elseif ($ranktouse > 0 && $ranktouse <= count($this->lines)) {
						$linecount = count($this->lines);
						for ($ii = $ranktouse; $ii <= $linecount; $ii++) {
							$this->updateRangOfLine($this->lines[$ii - 1]->id, $ii + 1);
						}
					}
					$this->lines[] = $this->line;
				}

				$this->db->commit();
				return $this->line->id;
			} else {
				$this->error = $this->line->error;
				dol_syslog(get_class($this)."::addlinefree error=".$this->error, LOG_ERR);
				$this->db->rollback();
				return -2;
			}
		} else {
			dol_syslog(get_class($this)."::addlinefree status of shipment must be Draft to allow use of ->addlinefree()", LOG_ERR);
			return -3;
		}
	}

	/**
	 * Update a simple expedition line.
	 *
	 * @param 	int		$rowid							ID of line
	 * @param 	float	$qty							Quantity
	 * @param 	string	$element_type					Element type
	 * @param	int		$fk_product      				Unused, product is preserved from the stored line
	 * @param 	?int	$fk_unit 						Code of the unit to use.
	 * @param   int		$rang             				Position of line
	 * @param 	string	$description					Description of line product
	 * @param 	int		$fk_parent					    ID of parent line. For a hierarchy of lines.
	 * @param 	int		$notrigger					    disable line update trigger
	 * @param	array<string,mixed>	$array_options		extrafields array
	 * @param	int|string	$fk_entrepot		Id of warehouse, -1 to keep current value
	 * @return	int										Return integer <0 if KO, >0 if OK
	 */
	public function updatelinefree($rowid, $qty, $element_type, $fk_product, $fk_unit, $rang, $description, $fk_parent, $notrigger, $array_options = array(), $fk_entrepot = -1)
	{
		global $mysoc, $langs, $user;

		if ($this->status == self::STATUS_DRAFT) {
			$this->db->begin();

			if (empty($qty)) {
				$qty = 0;
			}
			if (empty($rang)) {
				$rang = 0;
			}

			$qty = (float) $qty;
			$description = trim($description);

			// Fetch current line from the database and then clone the object and set it in $oldline property
			$line = new ExpeditionLigne($this->db);

			$result = $line->fetch($rowid);
			if ($result < 0) {
				$this->setErrorsFromObject($line);
				$this->db->rollback();
				return -1;
			}
			$result = $line->fetch_optionals();
			if ($result < 0) {
				$this->setErrorsFromObject($line);
				$this->db->rollback();
				return -1;
			}

			// Updating a shipment line does not change its stored product.
			$fk_product = (int) $line->fk_product;
			if ($fk_entrepot < 0) {
				$fk_entrepot = (int) $line->entrepot_id;
			}

			$result = $this->checkLineStockRequirements((int) $fk_product, $fk_entrepot, (float) $qty, null, true, true);
			if ($result < 0) {
				$this->db->rollback();
				return $result;
			}

			$staticline = clone $line;

			$line->oldline = $staticline;
			$this->line = $line;
			$this->line->context = $this->context;
			$this->line->rang = $rang;
			$this->line->fk_expedition = $this->id;
			$this->line->element_type = $element_type;
			$this->line->fk_product = $fk_product;
			$this->line->entrepot_id = (int) $fk_entrepot;
			$this->line->fk_entrepot = (int) $fk_entrepot;
			$this->line->qty = $qty;
			$this->line->fk_unit = $fk_unit;
			$this->line->fk_parent = $fk_parent;
			$this->line->description = $description;

			if (is_array($array_options) && count($array_options) > 0) {
				// We replace values in this->line->array_options only for entries defined into $array_options
				foreach ($array_options as $key => $value) {
					$this->line->array_options[$key] = $array_options[$key];
				}
			}

			$result = $this->line->update($user, $notrigger);

			// ExpeditionLigne::update() only writes fk_entrepot, qty and fk_unit, so the
			// description and the rank set above would be lost. They are written here rather
			// than in ExpeditionLigne::update() because that method is also used by the order
			// based paths, which build the line without a description and would erase it.
			if ($result > 0) {
				$sql = "UPDATE ".MAIN_DB_PREFIX.$this->line->table_element." SET";
				$sql .= " description = '".$this->db->escape($description)."'";
				$sql .= ", rang = ".((int) $rang);
				$sql .= " WHERE rowid = ".((int) $rowid);
				if (!$this->db->query($sql)) {
					$this->error = $this->db->lasterror();
					$this->errors[] = $this->error;
					dol_syslog(get_class($this)."::updatelinefree ".$this->error, LOG_ERR);
					$this->db->rollback();
					return -1;
				}
			}

			if ($result > 0) {
				// Reorder if child line
				if (!empty($fk_parent)) {
					$this->line_order(true, 'DESC');
				}

				$this->db->commit();
				return $result;
			} else {
				$this->error = $this->line->error;

				$this->db->rollback();
				return -1;
			}
		} else {
			$this->error = get_class($this)."::updatelinefree Shipment status makes operation forbidden";
			$this->errors = array('ShipmentStatusMakeOperationForbidden');
			return -2;
		}
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 * Add a shipment line with batch record
	 *
	 * @param 	array{detail:array<array{id_batch:int,q:int|float}>,qty:int|float,ix_l:int}	$dbatch		Array of value (key 'detail' -> Array, key 'qty' total quantity for line, key ix_l : original line index)
	 * @param	array<string,mixed>		$array_options		extrafields array
	 * @param	CommonObjectLine		$origin_line		Origin line (only from OrderLine at this moment)
	 * @return	int						Return integer <0 if KO, >0 if OK
	 */
	public function addline_batch($dbatch, $array_options = [], $origin_line = null)
	{
		// phpcs:enable
		global $langs;

		$num = count($this->lines);
		$linebatch = null;
		if ($dbatch['qty'] > 0 || ($dbatch['qty'] == 0 && getDolGlobalString('SHIPMENT_GETS_ALL_ORDER_PRODUCTS'))) {
			$line = new ExpeditionLigne($this->db);
			$tab = array();
			foreach ($dbatch['detail'] as $key => $value) {
				if ($value['q'] > 0 || ($value['q'] == 0 && getDolGlobalString('SHIPMENT_GETS_ALL_ORDER_PRODUCTS'))) {
					// $value['q']=qty to move
					// $value['id_batch']=id into llx_product_batch of record to move
					//var_dump($value);

					$linebatch = new ExpeditionLineBatch($this->db);
					$ret = $linebatch->fetchFromStock($value['id_batch']); // load serial, sellby, eatby
					if ($ret < 0) {
						$this->setErrorsFromObject($linebatch);
						return -1;
					}
					$linebatch->qty = $value['q'];
					if ($linebatch->qty == 0 && getDolGlobalString('SHIPMENT_GETS_ALL_ORDER_PRODUCTS')) {
						$linebatch->batch = null;
					}
					$tab[] = $linebatch;

					if (getDolGlobalString("STOCK_MUST_BE_ENOUGH_FOR_SHIPMENT", '0') && ($linebatch->qty > 0 || !getDolGlobalString('SHIPMENT_GETS_ALL_ORDER_PRODUCTS'))) {
						require_once DOL_DOCUMENT_ROOT.'/product/class/productbatch.class.php';
						$prod_batch = new Productbatch($this->db);
						$prod_batch->fetch($value['id_batch']);

						if ($prod_batch->qty < $linebatch->qty) {
							$langs->load("errors");
							$this->errors[] = $langs->trans('ErrorStockIsNotEnoughToAddProductOnShipment', $prod_batch->fk_product);
							dol_syslog(get_class($this)."::addline_batch error=Product ".$prod_batch->batch.": ".$this->errorsToString(), LOG_ERR);
							return -1;
						}
					}
				}
			}
			if (is_object($linebatch)) {
				$line->entrepot_id = $linebatch->fk_warehouse;
			}
			$line->origin_line_id = $dbatch['ix_l']; // deprecated
			$line->fk_elementdet = $dbatch['ix_l'];
			$line->qty = $dbatch['qty'];
			$line->detail_batch = $tab;
			if (!($line->rang > 0)) {
				$line->rang = $origin_line->rang;
			}
			if (!($line->fk_product > 0)) {
				$line->fk_product = $origin_line->fk_product;
			}

			// extrafields
			if (!getDolGlobalString('MAIN_EXTRAFIELDS_DISABLED') && is_array($array_options) && count($array_options) > 0) { // For avoid conflicts if trigger used
				$line->array_options = $array_options;
			}

			//var_dump($line);
			$this->lines[$num] = $line;
			return 1;
		}
		return 0;
	}

	/**
	 *  Update database
	 *
	 *  @param	User		$user        	User that modifies the record
	 *  @param  int<0,1>	$notrigger	    0=launch triggers after, 1=disable triggers
	 *  @return int 			  	     	Return integer <0 if KO, >0 if OK
	 */
	public function update($user = null, $notrigger = 0)
	{
		global $conf;
		$error = 0;

		// Clean parameters

		if (isset($this->ref)) {
			$this->ref = trim($this->ref);
		}
		if (isset($this->entity)) {
			$this->entity = (int) $this->entity;
		}
		if (isset($this->ref_customer)) {
			$this->ref_customer = trim($this->ref_customer);
		}
		if (isset($this->socid)) {
			$this->socid = (int) $this->socid;
		}
		if (isset($this->fk_user_author)) {
			$this->fk_user_author = (int) $this->fk_user_author;
		}
		if (isset($this->fk_user_valid)) {
			$this->fk_user_valid = (int) $this->fk_user_valid;
		}
		if (isset($this->fk_delivery_address)) {
			$this->fk_delivery_address = (int) $this->fk_delivery_address;
		}
		if (isset($this->shipping_method_id)) {
			$this->shipping_method_id = (int) $this->shipping_method_id;
		}
		if (isset($this->tracking_number)) {
			$this->tracking_number = trim($this->tracking_number);
		}
		if (isset($this->statut)) {
			$this->statut = (int) $this->statut;
		}
		if (isset($this->status)) {
			$this->status = (int) $this->status;
		}
		if (isset($this->trueDepth)) {
			$this->trueDepth = trim($this->trueDepth);
		}
		if (isset($this->trueWidth)) {
			$this->trueWidth = trim($this->trueWidth);
		}
		if (isset($this->trueHeight)) {
			$this->trueHeight = trim($this->trueHeight);
		}
		if (isset($this->size_units)) {
			$this->size_units = trim($this->size_units);
		}
		if (isset($this->weight_units)) {
			$this->weight_units = (int) $this->weight_units;
		}
		if (isset($this->trueWeight)) {
			$this->weight = trim((string) $this->trueWeight);
		}
		if (isset($this->note_private)) {
			$this->note_private = trim($this->note_private);
		}
		if (isset($this->note_public)) {
			$this->note_public = trim($this->note_public);
		}
		if (isset($this->model_pdf)) {
			$this->model_pdf = trim($this->model_pdf);
		}
		if (!empty($this->date_expedition)) {
			$this->date_shipping = $this->date_expedition;
		}

		// Check parameters
		// Put here code to add control on parameters values

		// Update request
		$sql = "UPDATE ".MAIN_DB_PREFIX."expedition SET";
		$sql .= " ref = ".(isset($this->ref) ? "'".$this->db->escape($this->ref)."'" : "null").",";
		$sql .= " ref_ext = ".(isset($this->ref_ext) ? "'".$this->db->escape($this->ref_ext)."'" : "null").",";
		$sql .= " ref_customer = ".(isset($this->ref_customer) ? "'".$this->db->escape($this->ref_customer)."'" : "null").",";
		$sql .= " fk_soc = ".(isset($this->socid) ? ((int) $this->socid) : "null").",";
		$sql .= " date_creation = ".(dol_strlen($this->date_creation) != 0 ? "'".$this->db->idate($this->date_creation)."'" : 'null').",";
		$sql .= " fk_user_author = ".(isset($this->fk_user_author) ? ((int) $this->fk_user_author) : "null").",";
		$sql .= " date_valid = ".(dol_strlen($this->date_valid) != 0 ? "'".$this->db->idate($this->date_valid)."'" : 'null').",";
		$sql .= " fk_user_valid = ".(isset($this->fk_user_valid) ? ((int) $this->fk_user_valid) : "null").",";
		$sql .= " date_expedition = ".(dol_strlen($this->date_shipping) != 0 ? "'".$this->db->idate($this->date_shipping)."'" : 'null').",";
		$sql .= " date_delivery = ".(dol_strlen($this->date_delivery) != 0 ? "'".$this->db->idate($this->date_delivery)."'" : 'null').",";
		$sql .= " fk_address = ".(isset($this->fk_delivery_address) ? ((int) $this->fk_delivery_address) : "null").",";
		$sql .= " fk_shipping_method = ".((isset($this->shipping_method_id) && $this->shipping_method_id > 0) ? ((int) $this->shipping_method_id) : "null").",";
		$sql .= " tracking_number = ".(isset($this->tracking_number) ? "'".$this->db->escape($this->tracking_number)."'" : "null").",";
		$sql .= " fk_statut = ".(isset($this->status) ? ((int) $this->status) : "null").",";
		$sql .= " fk_projet = ".(isset($this->fk_project) ? ((int) $this->fk_project) : "null").",";
		$sql .= " height = ".(($this->trueHeight != '') ? ((float) $this->trueHeight) : "null").",";
		$sql .= " width = ".(($this->trueWidth != '') ? ((float) $this->trueWidth) : "null").",";
		$sql .= " size_units = ".(isset($this->size_units) ? ((int) $this->size_units) : "null").",";
		$sql .= " size = ".(($this->trueDepth != '') ? ((float) $this->trueDepth) : "null").",";
		$sql .= " weight_units = ".(isset($this->weight_units) ? ((int) $this->weight_units) : "null").",";
		$sql .= " weight = ".(($this->trueWeight != '') ? ((float) $this->trueWeight) : "null").",";
		$sql .= " note_private = ".(isset($this->note_private) ? "'".$this->db->escape($this->note_private)."'" : "null").",";
		$sql .= " note_public = ".(isset($this->note_public) ? "'".$this->db->escape($this->note_public)."'" : "null").",";
		$sql .= " model_pdf = ".(isset($this->model_pdf) ? "'".$this->db->escape($this->model_pdf)."'" : "null").",";
		$sql .= " entity = ".((int) $conf->entity);
		$sql .= " WHERE rowid = ".((int) $this->id);

		$this->db->begin();

		dol_syslog(get_class($this)."::update", LOG_DEBUG);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$error++;
			$this->errors[] = "Error ".$this->db->lasterror();
		}

		// Actions on extra fields
		if (!$error) {
			$result = $this->insertExtraFields();
			if ($result < 0) {
				$error++;
			}
		}

		if (!$error && !$notrigger) {
			// Call trigger
			$result = $this->call_trigger('SHIPPING_MODIFY', $user);
			if ($result < 0) {
				$error++;
			}
			// End call triggers
		}

		// Commit or rollback
		if ($error) {
			foreach ($this->errors as $errmsg) {
				dol_syslog(get_class($this)."::update ".$errmsg, LOG_ERR);
				$this->error .= ($this->error ? ', '.$errmsg : $errmsg);
			}
			$this->db->rollback();
			return -1 * $error;
		} else {
			$this->db->commit();
			return 1;
		}
	}


	/**
	 * 	Cancel shipment.
	 *
	 * 	@param	User	$user				User making action
	 *  @param  int  	$notrigger 			Disable triggers
	 *  @param  bool 	$also_update_stock  Use true if the stock should be increased back (false by default)
	 * 	@return	int							Return >0 if OK, 0 if deletion done but failed to delete files, <0 if KO
	 */
	public function cancel($user, $notrigger = 0, $also_update_stock = false)
	{
		global $conf, $langs, $user;

		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

		$error = 0;
		$this->error = '';

		$this->db->begin();

		// Add a protection to refuse deleting if shipment has at least one delivery
		$this->fetchObjectLinked($this->id, 'shipping', 0, 'delivery'); // Get deliveries linked to this shipment
		if (isset($this->linkedObjectsIds['delivery']) && count($this->linkedObjectsIds['delivery']) > 0) {
			$this->error = 'ErrorThereIsSomeDeliveries';
			$error++;
		}

		if (!$error && !$notrigger) {
			// Call trigger
			$result = $this->call_trigger('SHIPPING_CANCEL', $user);
			if ($result < 0) {
				$error++;
			}
			// End call triggers
		}

		// Stock control
		$can_update_stock = isModEnabled('stock') && $also_update_stock &&
			((getDolGlobalInt('STOCK_CALCULATE_ON_SHIPMENT') && $this->status == self::STATUS_VALIDATED) ||
			((getDolGlobalInt('STOCK_CALCULATE_ON_SHIPMENT') || getDolGlobalInt('STOCK_CALCULATE_ON_SHIPMENT_CLOSE')) && $this->status == self::STATUS_CLOSED));
		if (!$error) {
			require_once DOL_DOCUMENT_ROOT."/product/stock/class/mouvementstock.class.php";

			$langs->load("agenda");

			// Loop on each product line to add a stock movement (contain sub-products)
			$sql = "SELECT ";
			$sql .= " ed.fk_product";
			$sql .= ", ed.qty, ed.fk_entrepot, ed.rowid as expeditiondet_id";
			$sql .= ", SUM(".$this->db->ifsql("pa.rowid IS NOT NULL", "1", "0").") as iskit";
			$sql .= ", ".$this->db->ifsql("pai.incdec IS NULL", "1", "pai.incdec")." as incdec";
			$sql .= " FROM ".$this->db->prefix()."expeditiondet as ed";
			$sql .= " LEFT JOIN ".$this->db->prefix()."product_association as pa ON pa.fk_product_pere = ed.fk_product";
			$sql .= " LEFT JOIN ".$this->db->prefix()."expeditiondet as edp ON edp.rowid = ed.fk_parent";
			$sql .= " LEFT JOIN ".$this->db->prefix()."product_association as pai ON pai.fk_product_pere = edp.fk_product AND pai.fk_product_fils = ed.fk_product";
			$sql .= " WHERE ed.fk_expedition = ".((int) $this->id);
			$sql .= " GROUP BY ed.fk_product, ed.qty, ed.fk_entrepot, ed.rowid, pai.incdec";
			$sql .= $this->db->order("ed.rowid", "DESC");

			dol_syslog(get_class($this)."::delete select details", LOG_DEBUG);
			$resql = $this->db->query($sql);
			if ($resql) {
				$cpt = $this->db->num_rows($resql);

				$shipmentlinebatch = new ExpeditionLineBatch($this->db);

				for ($i = 0; $i < $cpt; $i++) {
					dol_syslog(get_class($this)."::delete movement index ".$i);
					$obj = $this->db->fetch_object($resql);
					$line_id = (int) $obj->expeditiondet_id;

					// Reverse stock only if a movement was actually recorded at validation, incdec may have changed since.
					if ($can_update_stock && (empty($obj->iskit) || getDolGlobalInt('PRODUIT_SOUSPRODUITS_ALSO_ENABLE_PARENT_STOCK_MOVE')) && (!empty($obj->incdec) || $this->hasShippingMovement($obj->fk_product, $obj->fk_entrepot))) {
						$mouvS = new MouvementStock($this->db);
						// we do not log origin because it will be deleted
						$mouvS->origin = '';
						// get lot/serial
						$lotArray = null;
						if (isModEnabled('productbatch')) {
							$lotArray = $shipmentlinebatch->fetchAll($obj->expeditiondet_id);
							if (!is_array($lotArray)) {
								$error++;
								$this->errors[] = "Error ".$this->db->lasterror();
							}
						}

						if (empty($lotArray)) {
							// no lot/serial
							// We increment stock of product (and sub-products)
							// We use warehouse selected for each line
							$result = $mouvS->reception($user, $obj->fk_product, $obj->fk_entrepot, $obj->qty, 0, $langs->transnoentitiesnoconv("ShipmentCanceledInDolibarr", $this->ref), '', '', '', '', 0, '', 0, (empty($obj->iskit) ? 1 : 0)); // Price is set to 0, because we don't want to see WAP changed
							if ($result < 0) {
								$error++;
								$this->errors = array_merge($this->errors, $mouvS->errors);
								break;
							}
						} else {
							// We increment stock of batches
							// We use warehouse selected for each line
							foreach ($lotArray as $lot) {
								if (empty($lot->qty)) {
									continue;
								}
								$result = $mouvS->reception($user, $obj->fk_product, $obj->fk_entrepot, $lot->qty, 0, $langs->transnoentitiesnoconv("ShipmentCanceledInDolibarr", $this->ref), '', '', (string) $lot->batch, '', 0, '', 0, (empty($obj->iskit) ? 1 : 0)); // Price is set to 0, because we don't want to see WAP changed. Dates are not given: those of the lot are used (the copy on the line may be outdated)
								if ($result < 0) {
									$error++;
									$this->errors = array_merge($this->errors, $mouvS->errors);
									break;
								}
							}
							if ($error) {
								break; // break for loop in case of error
							}
						}
					}

					if (!$error) {
						// delete all children and batches of this shipment line
						$shipment_line = new ExpeditionLigne($this->db);
						$res = $shipment_line->fetch($line_id);
						if ($res > 0) {
							$result = $shipment_line->delete($user);
							if ($result < 0) {
								$error++;
								$this->errors[] = "Error ".$shipment_line->errorsToString();
							}
						} else {
							$error++;
							$this->errors[] = "Error ".$shipment_line->errorsToString();
						}
					}

					if ($error) {
						break;
					}
				}
			} else {
				$error++;
				$this->errors[] = "Error ".$this->db->lasterror();
			}
		}

		// No delete expedition
		if (!$error) {
			$sql = "SELECT rowid FROM ".$this->db->prefix()."expedition";
			$sql .= " WHERE rowid = ".((int) $this->id);

			if ($this->db->query($sql)) {
				if (!empty($this->origin) && $this->origin_id > 0) {
					$this->fetch_origin();
					$origin_object = $this->origin_object;
					'@phan-var-force Facture|Commande $origin_object';
					/** @var Commande $origin_object */
					if ($origin_object->status == Commande::STATUS_SHIPMENTONPROCESS) {     // If order source of shipment is "shipment in progress"
						// Check if there is no more shipment. If not, we can move back status of order to "validated" instead of "shipment in progress"
						$origin_object->loadExpeditions();
						if (count($origin_object->expeditions) <= 0) {
							$origin_object->setStatut(Commande::STATUS_VALIDATED);
						}
					}
				}

				$this->db->commit();

				// We delete PDFs
				$ref = dol_sanitizeFileName($this->ref);
				if (!empty($conf->expedition->dir_output)) {
					$dir = $conf->expedition->dir_output.'/sending/'.$ref;
					$file = $dir.'/'.$ref.'.pdf';
					if (file_exists($file)) {
						if (!dol_delete_file($file)) {
							return 0;
						}
					}
					if (file_exists($dir)) {
						if (!dol_delete_dir_recursive($dir)) {
							$this->error = $langs->trans("ErrorCanNotDeleteDir", $dir);
							return 0;
						}
					}
				}

				return 1;
			} else {
				$this->error = $this->db->lasterror()." - sql=$sql";
				$this->db->rollback();
				return -3;
			}
		} else {
			$this->db->rollback();
			return -2;
		}
	}

	/**
	 * 	Delete shipment.
	 * 	Warning, do not delete a shipment if a delivery is linked to (with table llx_element_element)
	 *
	 *  @param	?User		$user					User making the deletion
	 *  @param  int<0,1>  	$notrigger 				Disable triggers
	 *  @param  bool		$also_update_stock  	true if the stock should be increased back (false by default)
	 * 	@return	int									>0 if OK, 0 if deletion done but failed to delete files, <0 if KO
	 */
	public function delete($user = null, $notrigger = 0, $also_update_stock = false)
	{
		global $conf, $langs;

		if (empty($user)) {
			global $user;
		}

		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

		$error = 0;
		$this->error = '';

		$this->db->begin();

		// Add a protection to refuse deleting if shipment has at least one delivery
		$this->fetchObjectLinked($this->id, 'shipping', 0, 'delivery'); // Get deliveries linked to this shipment
		if (isset($this->linkedObjectsIds['delivery']) && count($this->linkedObjectsIds['delivery']) > 0) {
			$this->error = 'ErrorThereIsSomeDeliveries';
			$error++;
		}

		if (!$error && !$notrigger) {
			// Call trigger
			$result = $this->call_trigger('SHIPPING_DELETE', $user);
			if ($result < 0) {
				$error++;
			}
			// End call triggers
		}

		// Stock control
		$can_update_stock = isModEnabled('stock') && $also_update_stock &&
			((getDolGlobalInt('STOCK_CALCULATE_ON_SHIPMENT') && $this->status == self::STATUS_VALIDATED) ||
			((getDolGlobalInt('STOCK_CALCULATE_ON_SHIPMENT') || getDolGlobalInt('STOCK_CALCULATE_ON_SHIPMENT_CLOSE')) && $this->status == self::STATUS_CLOSED));
		if (!$error) {
			require_once DOL_DOCUMENT_ROOT."/product/stock/class/mouvementstock.class.php";

			$langs->load("agenda");

			// we try deletion of batch line even if module batch not enabled in case of the module were enabled and disabled previously
			$shipmentlinebatch = new ExpeditionLineBatch($this->db);

			// Loop on each product line to add a stock movement (contain sub-products)
			$sql = "SELECT ";
			$sql .= " ed.fk_product";
			$sql .= ", ed.qty, ed.fk_entrepot, ed.rowid as expeditiondet_id";
			$sql .= ", SUM(".$this->db->ifsql("pa.rowid IS NOT NULL", "1", "0").") as iskit";
			$sql .= ", ".$this->db->ifsql("pai.incdec IS NULL", "1", "pai.incdec")." as incdec";
			$sql .= " FROM ".$this->db->prefix()."expeditiondet as ed";
			$sql .= " LEFT JOIN ".$this->db->prefix()."product_association as pa ON pa.fk_product_pere = ed.fk_product";
			$sql .= " LEFT JOIN ".$this->db->prefix()."expeditiondet as edp ON edp.rowid = ed.fk_parent";
			$sql .= " LEFT JOIN ".$this->db->prefix()."product_association as pai ON pai.fk_product_pere = edp.fk_product AND pai.fk_product_fils = ed.fk_product";
			$sql .= " WHERE ed.fk_expedition = ".((int) $this->id);
			$sql .= " GROUP BY ed.fk_product, ed.qty, ed.fk_entrepot, ed.rowid, pai.incdec";
			$sql .= $this->db->order("ed.rowid", "DESC");

			dol_syslog(get_class($this)."::delete select details", LOG_DEBUG);
			$resql = $this->db->query($sql);
			if ($resql) {
				$cpt = $this->db->num_rows($resql);
				for ($i = 0; $i < $cpt; $i++) {
					dol_syslog(get_class($this)."::delete movement index ".$i);
					$obj = $this->db->fetch_object($resql);
					$line_id = (int) $obj->expeditiondet_id;

					// Reverse stock only if a movement was actually recorded at validation, incdec may have changed since.
					if ($can_update_stock && (empty($obj->iskit) || getDolGlobalInt('PRODUIT_SOUSPRODUITS_ALSO_ENABLE_PARENT_STOCK_MOVE')) && (!empty($obj->incdec) || $this->hasShippingMovement($obj->fk_product, $obj->fk_entrepot))) {
						$mouvS = new MouvementStock($this->db);
						// we do not log origin because it will be deleted
						$mouvS->origin = '';
						// get lot/serial
						$lotArray = $shipmentlinebatch->fetchAll($line_id);
						if (!is_array($lotArray)) {
							$error++;
							$this->errors[] = "Error ".$this->db->lasterror();
						}
						if (empty($lotArray)) {
							// no lot/serial
							// We increment stock of product (disable for sub-products : already in shipment lines)
							// We use warehouse selected for each line
							$result = $mouvS->reception($user, $obj->fk_product, $obj->fk_entrepot, $obj->qty, 0, $langs->transnoentitiesnoconv("ShipmentDeletedInDolibarr", $this->ref), '', '', '', '', 0, '', 0, (empty($obj->iskit) ? 1 : 0)); // Price is set to 0, because we don't want to see WAP changed
							if ($result < 0) {
								$error++;
								$this->errors = array_merge($this->errors, $mouvS->errors);
								break;
							}
						} else {
							// We increment stock of batches
							// We use warehouse selected for each line
							foreach ($lotArray as $lot) {
								if (empty($lot->qty)) {
									continue;
								}
								$result = $mouvS->reception($user, $obj->fk_product, $obj->fk_entrepot, $lot->qty, 0, $langs->transnoentitiesnoconv("ShipmentDeletedInDolibarr", $this->ref), '', '', (string) $lot->batch, '', 0, '', 0, (empty($obj->iskit) ? 1 : 0)); // Price is set to 0, because we don't want to see WAP changed. Dates are not given: those of the lot are used (the copy on the line may be outdated)
								if ($result < 0) {
									$error++;
									$this->errors = array_merge($this->errors, $mouvS->errors);
									break;
								}
							}
							if ($error) {
								break; // break for loop in case of error
							}
						}
					}

					if (!$error) {
						// delete all children and batches of this shipment line
						$shipment_line = new ExpeditionLigne($this->db);
						$res = $shipment_line->fetch($line_id);
						if ($res > 0) {
							$result = $shipment_line->delete($user);
							if ($result < 0) {
								$error++;
								$this->errors[] = "Error ".$shipment_line->errorsToString();
							}
						} else {
							$error++;
							$this->errors[] = "Error ".$shipment_line->errorsToString();
						}
					}

					if ($error) {
						break;
					}
				}
			} else {
				$error++;
				$this->errors[] = "Error ".$this->db->lasterror();
			}
		}

		if (!$error) {
			// Delete linked object
			$res = $this->deleteObjectLinked();
			if ($res < 0) {
				$error++;
			}

			// delete extrafields
			$res = $this->deleteExtraFields();
			if ($res < 0) {
				$error++;
			}

			if (!$error) {
				// Delete linked contacts
				$res = $this->delete_linked_contact();
				if ($res < 0) {
					$error++;
				}
			}
			if (!$error) {
				$sql = "DELETE FROM ".$this->db->prefix()."expedition";
				$sql .= " WHERE rowid = ".((int) $this->id);

				if ($this->db->query($sql)) {
					if (!empty($this->origin) && $this->origin_id > 0) {
						$this->fetch_origin();
						$origin_object = $this->origin_object;
						'@phan-var-force Facture|Commande $origin_object';
						if ($origin_object->status == Commande::STATUS_SHIPMENTONPROCESS) {     // If order source of shipment is "shipment in progress"
							// Check if there is no more shipment. If not, we can move back status of order to "validated" instead of "shipment in progress"
							$origin_object->loadExpeditions();
							if (count($origin_object->expeditions) <= 0) {
								$origin_object->setStatut(Commande::STATUS_VALIDATED);
							}
						}
					}

					$this->db->commit();

					// Delete record into ECM index (Note that delete is also done when deleting files with the dol_delete_dir_recursive
					$this->deleteEcmFiles(0);	 // Deleting files physically is done later with the dol_delete_dir_recursive
					$this->deleteEcmFiles(1);	 // Deleting files physically is done later with the dol_delete_dir_recursive

					// We delete PDFs
					$ref = dol_sanitizeFileName($this->ref);
					if (!empty($conf->expedition->dir_output) && !empty($ref)) {
						$dir = $conf->expedition->dir_output . '/sending/' . $ref;
						$file = $dir . '/' . $ref . '.pdf';
						if (file_exists($file)) {
							if (!dol_delete_file($file)) {
								return 0;
							}
						}
						if (file_exists($dir)) {
							if (!dol_delete_dir_recursive($dir)) {
								$this->error = $langs->trans("ErrorCanNotDeleteDir", $dir);
								return 0;
							}
						}
					}

					return 1;
				} else {
					$this->error = $this->db->lasterror()." - sql=$sql";
					$this->db->rollback();
					return -3;
				}
			} else {
				$this->db->rollback();
				return -2;
			}
		} else {
			$this->db->rollback();
			return -1;
		}
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 *	Load lines
	 *
	 *	@return	int		>0 if OK, Otherwise if KO
	 */
	public function fetch_lines()
	{
		// phpcs:enable
		global $mysoc;

		$this->lines = array();

		// NOTE: This fetch_lines is special because it groups all lines with the same origin_line_id into one line.
		// TODO: See if we can restore a common fetch_lines (one line = one record)

		// Common columns of shipment line and product, shared by all UNION branches
		$sqlcommon = ", ed.rowid as line_id, ed.qty as qty_shipped, ed.fk_element, ed.fk_elementdet, ed.element_type, ed.fk_entrepot, ed.extraparams";
		$sqlcommon .= ", p.ref as product_ref, p.label as product_label, p.fk_product_type, p.barcode as product_barcode";
		$sqlcommon .= ", p.weight, p.weight_units, p.length, p.length_units, p.width, p.width_units, p.height, p.height_units";
		$sqlcommon .= ", p.surface, p.surface_units, p.volume, p.volume_units, p.tosell as product_tosell, p.tobuy as product_tobuy";
		$sqlcommon .= ", p.tobatch as product_tobatch, p.stockable_product";

		$sqlunion = array();

		// Lines linked to a source object line. The element_type column must be checked, so a line is never
		// resolved against a source table of a different type (a propaldet rowid is not a commandedet rowid).
		$srctablearray = array(
			'cd' => array('table' => 'commandedet', 'types' => "'commande','order'"),
			'pd' => array('table' => 'propaldet', 'types' => "'propal'")
		);
		foreach ($srctablearray as $alias => $srcinfo) {
			$sqlsrc = "SELECT ".$this->db->sanitize($alias).".rowid, ".$this->db->sanitize($alias).".fk_product, ".$this->db->sanitize($alias).".label as custom_label, ".$this->db->sanitize($alias).".description, ".$this->db->sanitize($alias).".qty as qty_asked, ".$this->db->sanitize($alias).".product_type, ".$this->db->sanitize($alias).".fk_unit";
			$sqlsrc .= ", ".$this->db->sanitize($alias).".total_ht, ".$this->db->sanitize($alias).".total_localtax1, ".$this->db->sanitize($alias).".total_localtax2, ".$this->db->sanitize($alias).".total_ttc, ".$this->db->sanitize($alias).".total_tva";
			$sqlsrc .= ", ".$this->db->sanitize($alias).".fk_remise_except, ".$this->db->sanitize($alias).".fk_product_fournisseur_price as fk_fournprice";
			$sqlsrc .= ", ".$this->db->sanitize($alias).".vat_src_code, ".$this->db->sanitize($alias).".tva_tx, ".$this->db->sanitize($alias).".localtax1_tx, ".$this->db->sanitize($alias).".localtax2_tx, ".$this->db->sanitize($alias).".localtax1_type, ".$this->db->sanitize($alias).".localtax2_type, ".$this->db->sanitize($alias).".info_bits, ".$this->db->sanitize($alias).".price, ".$this->db->sanitize($alias).".subprice, ".$this->db->sanitize($alias).".remise_percent, ".$this->db->sanitize($alias).".buy_price_ht as pa_ht";
			$sqlsrc .= ", ".$this->db->sanitize($alias).".fk_multicurrency, ".$this->db->sanitize($alias).".multicurrency_code, ".$this->db->sanitize($alias).".multicurrency_subprice, ".$this->db->sanitize($alias).".multicurrency_total_ht, ".$this->db->sanitize($alias).".multicurrency_total_tva, ".$this->db->sanitize($alias).".multicurrency_total_ttc, ".$this->db->sanitize($alias).".rang, ".$this->db->sanitize($alias).".date_start, ".$this->db->sanitize($alias).".date_end, ".$this->db->sanitize($alias).".special_code";
			$sqlsrc .= $sqlcommon;
			$sqlsrc .= ", CASE WHEN ed.rang IS NULL OR ed.rang = 0 THEN ".$this->db->sanitize($alias).".rang ELSE ed.rang END as sortorder";
			$sqlsrc .= ", ed.fk_elementdet as sortgroup";
			$sqlsrc .= " FROM ".MAIN_DB_PREFIX."expeditiondet as ed";
			$sqlsrc .= " INNER JOIN ".MAIN_DB_PREFIX.$this->db->sanitize($srcinfo['table'])." as ".$this->db->sanitize($alias)." ON ed.fk_elementdet = ".$this->db->sanitize($alias).".rowid AND ed.element_type IN (".$this->db->sanitize($srcinfo['types'], 1).")";
			$sqlsrc .= " LEFT JOIN ".MAIN_DB_PREFIX."product as p ON p.rowid = ".$this->db->sanitize($alias).".fk_product";
			$sqlsrc .= " WHERE ed.fk_expedition = ".((int) $this->id);
			$sqlunion[] = $sqlsrc;
		}

		// Standalone lines, or lines with a source type we do not know: loaded without source object data
		$sqlfree = "SELECT ed.rowid, ed.fk_product, '' as custom_label, ed.description, ed.qty as qty_asked, COALESCE(p.fk_product_type, 0) as product_type, ed.fk_unit";
		$sqlfree .= ", 0 as total_ht, 0 as total_localtax1, 0 as total_localtax2, 0 as total_ttc, 0 as total_tva";
		$sqlfree .= ", NULL as fk_remise_except, NULL as fk_fournprice";
		$sqlfree .= ", '' as vat_src_code, 0 as tva_tx, 0 as localtax1_tx, 0 as localtax2_tx, '' as localtax1_type, '' as localtax2_type, 0 as info_bits, 0 as price, 0 as subprice, 0 as remise_percent, 0 as pa_ht";
		$sqlfree .= ", 0 as fk_multicurrency, '' as multicurrency_code, 0 as multicurrency_subprice, 0 as multicurrency_total_ht, 0 as multicurrency_total_tva, 0 as multicurrency_total_ttc, ed.rang, NULL as date_start, NULL as date_end, 0 as special_code";
		$sqlfree .= $sqlcommon;
		$sqlfree .= ", ed.rang as sortorder, ed.rowid as sortgroup";
		$sqlfree .= " FROM ".MAIN_DB_PREFIX."expeditiondet as ed";
		$sqlfree .= " LEFT JOIN ".MAIN_DB_PREFIX."product as p ON p.rowid = ed.fk_product";
		$sqlfree .= " WHERE ed.fk_expedition = ".((int) $this->id);
		$sqlfree .= " AND (ed.element_type IS NULL OR ed.element_type = '' OR ed.element_type NOT IN ('commande', 'order', 'propal'))";
		$sqlunion[] = $sqlfree;

		$sql = "SELECT * FROM (".implode(" UNION ALL ", $sqlunion).") as shipmentlines";
		$sql .= " ORDER BY sortorder, sortgroup, line_id";

		dol_syslog(get_class($this)."::fetch_lines", LOG_DEBUG);
		$resql = $this->db->query($sql);
		if ($resql) {
			include_once DOL_DOCUMENT_ROOT.'/core/lib/price.lib.php';

			$num = $this->db->num_rows($resql);
			$i = 0;
			$line = new ExpeditionLigne($this->db);
			$lineindex = 0;
			$originline = '';		// Key of current group of lines: element_type + '#' + fk_elementdet, or 'shipping' + '#' + line_id

			$this->total_ht = 0;
			$this->total_tva = 0;
			$this->total_ttc = 0;
			$this->total_localtax1 = 0;
			$this->total_localtax2 = 0;

			$this->multicurrency_total_ht = 0;
			$this->multicurrency_total_tva = 0;
			$this->multicurrency_total_ttc = 0;

			$shipmentlinebatch = new ExpeditionLineBatch($this->db);

			$line = new ExpeditionLigne($this->db); // always set $line for PHAN analyser. @phan-var-force muse be used after an assignation, and there is no assignation for $line.
			while ($i < $num) {
				$obj = $this->db->fetch_object($resql);

				$currentlinekey = (!empty($obj->fk_elementdet) ? $obj->element_type.'#'.$obj->fk_elementdet : 'shipping#'.$obj->line_id);
				if ($originline !== '' && $originline === $currentlinekey) {
					// '@phan-var-force ExpeditionLigne $line'; // $line from previous loop
					$line->entrepot_id = 0; // entrepod_id in details_entrepot
					$line->qty_shipped += $obj->qty_shipped;
				} else {
					$line = new ExpeditionLigne($this->db);		// new group to start
					$line->entrepot_id = $obj->fk_entrepot;	// this is a property of a shipment line
					$line->qty_shipped = $obj->qty_shipped;	// this is a property of a shipment line
				}

				$detail_entrepot              = new stdClass();
				$detail_entrepot->entrepot_id = $obj->fk_entrepot;
				$detail_entrepot->qty_shipped = $obj->qty_shipped;
				$detail_entrepot->line_id     = $obj->line_id;
				$line->details_entrepot[]     = $detail_entrepot;

				$line->line_id          = $obj->line_id; // TODO deprecated
				$line->rowid            = $obj->line_id; // TODO deprecated
				$line->id               = $obj->line_id;

				$line->fk_origin = 'orderline';	// TODO deprecated, we already have element_type that can be use to guess type of line

				$line->fk_element 		= $obj->fk_element;
				$line->origin_id 		= $obj->fk_element;
				$line->fk_elementdet 	= $obj->fk_elementdet;
				$line->origin_line_id 	= $obj->fk_elementdet;
				$line->element_type 	= $obj->element_type;

				$line->fk_expedition    = $this->id; // id of parent

				$line->stockable_product = $obj->stockable_product;
				$line->product_type     = $obj->product_type;
				$line->fk_product     	= $obj->fk_product;
				$line->fk_product_type	= $obj->fk_product_type;
				$line->ref = $obj->product_ref; // TODO deprecated
				$line->product_ref = $obj->product_ref;
				$line->product_label = $obj->product_label;
				$line->product_barcode = $obj->product_barcode; // Barcode number product
				$line->product_tosell = $obj->product_tosell;
				$line->product_tobuy = $obj->product_tobuy;
				$line->product_tobatch = $obj->product_tobatch;
				$line->fk_fournprice = $obj->fk_fournprice;
				$line->label = $obj->custom_label;

				$line->description    	= $obj->description;
				$line->desc		    	= $obj->description;

				$line->qty_asked      	= $obj->qty_asked;
				$line->rang = $obj->rang;
				$line->weight         	= $obj->weight;
				$line->weight_units   	= $obj->weight_units;
				$line->length         	= $obj->length;
				$line->length_units   	= $obj->length_units;
				$line->width           = $obj->width;
				$line->width_units     = $obj->width_units;
				$line->height           = $obj->height;
				$line->height_units     = $obj->height_units;
				$line->surface        	= $obj->surface;
				$line->surface_units = $obj->surface_units;
				$line->volume         	= $obj->volume;
				$line->volume_units         = $obj->volume_units;
				$line->stockable_product    = $obj->stockable_product;
				$line->fk_unit              = $obj->fk_unit;

				$line->extraparams = !empty($obj->extraparams) ? (array) json_decode($obj->extraparams, true) : array();

				$line->pa_ht = $obj->pa_ht;

				// Local taxes
				$localtax_array = array(0 => $obj->localtax1_type, 1 => $obj->localtax1_tx, 2 => $obj->localtax2_type, 3 => $obj->localtax2_tx);
				$localtax1_tx = get_localtax($obj->tva_tx, 1, $this->thirdparty);
				$localtax2_tx = get_localtax($obj->tva_tx, 2, $this->thirdparty);

				// For invoicing
				$tabprice = calcul_price_total($obj->qty_shipped, $obj->subprice, $obj->remise_percent, $obj->tva_tx, $localtax1_tx, $localtax2_tx, 0, 'HT', $obj->info_bits, $obj->fk_product_type, $mysoc, $localtax_array); // We force type to 0
				$line->desc = $obj->description; // We need ->desc because some code into CommonObject use desc (property defined for other elements)
				$line->qty = $line->qty_shipped;
				$line->total_ht = (float) $tabprice[0];
				$line->total_localtax1 	= (float) $tabprice[9];
				$line->total_localtax2 	= (float) $tabprice[10];
				$line->total_ttc	 	= (float) $tabprice[2];
				$line->total_tva	 	= (float) $tabprice[1];
				$line->vat_src_code = $obj->vat_src_code;
				$line->tva_tx = $obj->tva_tx;
				$line->localtax1_tx 	= $obj->localtax1_tx;
				$line->localtax2_tx 	= $obj->localtax2_tx;
				$line->info_bits = $obj->info_bits;
				$line->price = $obj->price;
				$line->subprice = $obj->subprice;
				$line->fk_remise_except = $obj->fk_remise_except;
				$line->remise_percent = $obj->remise_percent;

				$this->total_ht += $tabprice[0];
				$this->total_tva += $tabprice[1];
				$this->total_ttc += $tabprice[2];
				$this->total_localtax1 += $tabprice[9];
				$this->total_localtax2 += $tabprice[10];

				$line->date_start       = $this->db->jdate($obj->date_start);
				$line->date_end         = $this->db->jdate($obj->date_end);

				$line->special_code     = $obj->special_code;

				// Multicurrency
				$this->fk_multicurrency = $obj->fk_multicurrency;
				$this->multicurrency_code = $obj->multicurrency_code;
				$line->multicurrency_subprice 	= $obj->multicurrency_subprice;
				$line->multicurrency_total_ht 	= $obj->multicurrency_total_ht;
				$line->multicurrency_total_tva 	= $obj->multicurrency_total_tva;
				$line->multicurrency_total_ttc 	= $obj->multicurrency_total_ttc;

				$this->multicurrency_total_ht 	+= $obj->multicurrency_total_ht;
				$this->multicurrency_total_tva 	+= $obj->multicurrency_total_tva;
				$this->multicurrency_total_ttc 	+= $obj->multicurrency_total_ttc;

				// Detail of batch
				if (isModEnabled('productbatch') && $obj->line_id > 0 && $obj->product_tobatch > 0) {
					if ($originline !== $currentlinekey) {
						$line->detail_batch = array();
					}
					$newdetailbatch = $shipmentlinebatch->fetchAll($obj->line_id, $obj->fk_product);

					if (is_array($newdetailbatch)) {
						if ($originline !== $currentlinekey) {
							$line->detail_batch = $newdetailbatch;
						} else {
							$line->detail_batch = array_merge($line->detail_batch, $newdetailbatch);
						}
					}
				}

				// virtual product : find all children stock (group by product id and warehouse id)
				if (getDolGlobalInt('PRODUIT_SOUSPRODUITS')) {
					$detail_children = array(); // detail by product : array of [warehouse_id => total_qty]
					$line_child_list = array();
					$res = $line->findAllChild($line->id, $line_child_list, 1);
					if ($res > 0) {
						foreach ($line_child_list as $child_line) {
							foreach ($child_line as $child_obj) {
								$child_product_id = (int) $child_obj->fk_product;
								$child_warehouse_id = (int) $child_obj->fk_warehouse;

								if ($child_warehouse_id > 0) {
									// child quantities group by warehouses
									if (!isset($detail_children[$child_product_id])) {
										$detail_children[$child_product_id] = array();
									}
									if (!isset($detail_children[$child_product_id][$child_warehouse_id])) {
										$detail_children[$child_product_id][$child_warehouse_id] = 0;
									}
									$detail_children[$child_product_id][$child_warehouse_id] += $child_obj->qty;
								}
							}
						}
					}
					$line->detail_children = $detail_children;
				}

				$line->fetch_optionals();

				if ($originline !== $currentlinekey) {
					$this->lines[$lineindex] = $line;
					$lineindex++;
				} else {
					$line->total_ht += $tabprice[0];
					$line->total_localtax1 += $tabprice[9];
					$line->total_localtax2 += $tabprice[10];
					$line->total_ttc += $tabprice[2];
					$line->total_tva += $tabprice[1];
				}

				$i++;
				$originline = $currentlinekey;
			}
			$this->db->free($resql);
			return 1;
		} else {
			$this->error = $this->db->error();
			return -3;
		}
	}

	/**
	 *	Count the standalone shipments (shipments without source object, like a sales order) of the current entity.
	 *	A shipment is standalone when no object is linked as its source, the same rule as for origin_id into fetch().
	 *
	 *	@return	int		Number of standalone shipments, <0 if KO
	 */
	public function countStandalone()
	{
		global $conf;

		$sql = "SELECT COUNT(e.rowid) as nb";
		$sql .= " FROM ".MAIN_DB_PREFIX.$this->table_element." as e";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."element_element as el ON el.fk_target = e.rowid AND el.targettype = '".$this->db->escape($this->element)."' AND el.sourcetype = 'commande'";
		$sql .= " WHERE e.entity = ".((int) $conf->entity);
		$sql .= " AND el.rowid IS NULL";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);

		return (int) $obj->nb;
	}


	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 *	Load lines of simple shipment
	 *
	 *	@return	int		>0 if OK, Otherwise if KO
	 */
	public function fetch_lines_free()
	{
		// phpcs:enable
		global $mysoc;

		$this->lines = array();

		$sql = 'SELECT ed.rowid, ed.fk_expedition, ed.fk_entrepot, ed.fk_product, ed.fk_parent, ed.fk_unit, ed.description, ed.fk_elementdet, ed.fk_element, ed.element_type, ed.qty, ed.rang';
		$sql .= ', p.ref as product_ref, p.label as product_label, p.fk_product_type, p.barcode as product_barcode';
		$sql .= ', p.weight, p.weight_units, p.volume, p.volume_units';
		$sql .= ' FROM '.MAIN_DB_PREFIX.$this->table_element_line.' as ed';
		$sql .= ' LEFT JOIN '.MAIN_DB_PREFIX.'product as p ON (p.rowid = ed.fk_product)';
		$sql .= ' WHERE ed.fk_expedition = '.((int) $this->id);
		$sql .= ' ORDER BY ed.rang, ed.rowid';

		dol_syslog(get_class($this)."::fetch_lines_free", LOG_DEBUG);
		$result = $this->db->query($sql);
		if ($result) {
			$num = $this->db->num_rows($result);

			$i = 0;
			while ($i < $num) {
				$objp = $this->db->fetch_object($result);

				$line = new ExpeditionLigne($this->db);

				$line->rowid            = $objp->rowid;
				$line->id				= $objp->rowid;
				$line->fk_expedition	= $this->id;
				$line->description      = $objp->description;
				$line->desc				= $objp->description;
				$line->qty              = $objp->qty;
				$line->qty_shipped      = $objp->qty;	// Same properties as fetch_lines(): read by the PDF models and getTotalWeightVolume()
				$line->fk_entrepot      = $objp->fk_entrepot;
				$line->entrepot_id      = $objp->fk_entrepot;
				$line->fk_product       = $objp->fk_product;
				$line->product_type     = (int) $objp->fk_product_type;
				$line->fk_product_type  = $objp->fk_product_type;
				$line->product_ref      = $objp->product_ref;
				$line->product_label    = $objp->product_label;
				$line->product_barcode  = $objp->product_barcode;
				$line->weight           = $objp->weight;
				$line->weight_units     = $objp->weight_units;
				$line->volume           = $objp->volume;
				$line->volume_units     = $objp->volume_units;
				$line->fk_parent        = $objp->fk_parent;
				$line->rang             = $objp->rang;
				$line->fk_element 		= $objp->fk_element;
				$line->fk_unit          = $objp->fk_unit;
				$line->fk_elementdet 	= $objp->fk_elementdet;
				$line->element_type     = $objp->element_type;
				$line->fetch_optionals();

				$this->lines[$i] = $line;

				$i++;
			}

			$this->db->free($result);

			return 1;
		} else {
			$this->error = $this->db->error();
			return -3;
		}
	}

	/**
	 * 	Create an array of shipment lines
	 *
	 * 	@return int		>0 if OK, <0 if KO
	 */
	public function getLinesArray()
	{
		return $this->fetch_lines_free();
	}

	/**
	 *  Delete detail line
	 *
	 *  @param		User	$user			User making deletion
	 *  @param		int		$lineid			Id of line to delete
	 *  @return     int         			>0 if OK, <0 if KO
	 */
	public function deleteLine($user, $lineid)
	{
		global $user;

		if ($this->status == self::STATUS_DRAFT) {
			$this->db->begin();

			$line = new ExpeditionLigne($this->db);

			// For triggers
			$line->fetch($lineid);

			if ($this->id > 0 && (int) $line->fk_expedition !== (int) $this->id) {
				$this->db->rollback();
				$this->error = 'ErrorLineIDDoesNotMatchWithObjectID';
				return -1;
			}

			if ($line->delete($user) > 0) {
				//$this->update_price(1);

				$this->db->commit();
				return 1;
			} else {
				$this->db->rollback();
				return -1;
			}
		} else {
			$this->error = 'ErrorDeleteLineNotAllowedByObjectStatus';
			return -2;
		}
	}


	/**
	 * getTooltipContentArray
	 * @param array<string,mixed> $params params to construct tooltip data
	 * @since v18
	 * @return array{picto?:string,ref?:string,refsupplier?:string,label?:string,date?:string,date_echeance?:string,amountht?:string,total_ht?:string,totaltva?:string,amountlt1?:string,amountlt2?:string,amountrevenustamp?:string,totalttc?:string}|array{optimize:string}
	 */
	public function getTooltipContentArray($params)
	{
		global $conf, $langs;

		$langs->load('sendings');

		$nofetch = !empty($params['nofetch']);

		$datas = array();
		$datas['picto'] = img_picto('', $this->picto).' <u class="paddingrightonly">'.$langs->trans("Shipment").'</u>';
		if (isset($this->status)) {
			$datas['picto'] .= ' '.$this->getLibStatut(5);
		}
		$datas['ref'] = '<br><b>'.$langs->trans('Ref').':</b> '.$this->ref;
		$datas['refcustomer'] = '<br><b>'.$langs->trans('RefCustomer').':</b> '.($this->ref_customer ? $this->ref_customer : $this->ref_client);
		if (!$nofetch) {
			$langs->load('companies');
			if (empty($this->thirdparty)) {
				$this->fetch_thirdparty();
			}
			$datas['customer'] = '<br><b>'.$langs->trans('Customer').':</b> '.$this->thirdparty->getNomUrl(1, '', 0, 1);
		}

		return $datas;
	}

	/**
	 *	Return clickable link of object (with eventually picto)
	 *
	 *	@param      int			$withpicto      			Add picto into link
	 *	@param      string		$option         			Where the link point to
	 *	@param      int			$max          				Max length to show
	 *	@param      int			$short						Use short labels
	 *  @param      int         $notooltip      			1=No tooltip
	 *  @param      int     	$save_lastsearch_value		-1=Auto, 0=No save of lastsearch_values when clicking, 1=Save lastsearch_values whenclicking
	 *  @param      int         $addlinktonotes				1=Add link to notes
	 *	@return     string          						String with URL
	 */
	public function getNomUrl($withpicto = 0, $option = '', $max = 0, $short = 0, $notooltip = 0, $save_lastsearch_value = -1, $addlinktonotes = 0)
	{
		global $langs, $hookmanager, $user;

		$result = '';
		$params = [
			'id' => $this->id,
			'objecttype' => $this->element,
			'option' => $option,
			'nofetch' => 1,
		];
		$classfortooltip = 'classfortooltip';
		$dataparams = '';
		if (getDolGlobalInt('MAIN_ENABLE_AJAX_TOOLTIP')) {
			$classfortooltip = 'classforajaxtooltip';
			$dataparams = ' data-params="'.dol_escape_htmltag(json_encode($params)).'"';
			$label = '';
		} else {
			$label = implode($this->getTooltipContentArray($params));
		}

		$url = DOL_URL_ROOT.'/expedition/card.php?id='.$this->id;

		if ($short) {
			return $url;
		}

		if ($option !== 'nolink') {
			// Add param to save lastsearch_values or not
			$add_save_lastsearch_values = ($save_lastsearch_value == 1 ? 1 : 0);
			if ($save_lastsearch_value == -1 && isset($_SERVER["PHP_SELF"]) && preg_match('/list\.php/', $_SERVER["PHP_SELF"])) {
				$add_save_lastsearch_values = 1;
			}
			if ($add_save_lastsearch_values) {
				$url .= '&save_lastsearch_values=1';
			}
		}

		$linkclose = '';
		if (empty($notooltip)) {
			if (getDolGlobalString('MAIN_OPTIMIZEFORTEXTBROWSER')) {
				$label = $langs->trans("Shipment");
				$linkclose .= ' alt="'.dolPrintHTMLForAttribute($label).'"';
			}
			$linkclose .= ($label ? ' title="'.dolPrintHTMLForAttribute($label).'"' : ' title="tocomplete"');
			$linkclose .= $dataparams.' class="'.$classfortooltip.'"';
		}

		$linkstart = '<a href="'.$url.'"';
		$linkstart .= $linkclose.'>';
		$linkend = '</a>';

		$result .= $linkstart;
		if ($withpicto) {
			$result .= img_object(($notooltip ? '' : $label), ($this->picto ? $this->picto : 'generic'), ($notooltip ? (($withpicto != 2) ? 'class="paddingright"' : '') : 'class="'.(($withpicto != 2) ? 'paddingright ' : '').'"'), 0, 0, $notooltip ? 0 : 1);
		}
		if ($withpicto != 2) {
			$result .= $this->ref;
		}
		$result .= $linkend;

		if ($addlinktonotes) {
			$txttoshow = ($user->socid > 0 ? $this->note_public : $this->note_private);
			if ($txttoshow) {
				$notetoshow = $langs->trans("ViewPrivateNote").':<br>'.dol_string_nohtmltag($txttoshow, 1);
				$result .= ' <span class="note inline-block">';
				$result .= '<a href="'.DOL_URL_ROOT.'/expedition/note.php?id='.$this->id.'" class="classfortooltip" title="'.dol_escape_htmltag($notetoshow).'">';
				$result .= img_picto('', 'note');
				$result .= '</a>';
				$result .= '</span>';
			}
		}

		global $action;
		$hookmanager->initHooks(array($this->element . 'dao'));
		$parameters = array('id' => $this->id, 'getnomurl' => &$result);
		$reshook = $hookmanager->executeHooks('getNomUrl', $parameters, $this, $action); // Note that $action and $object may have been modified by some hooks
		if ($reshook > 0) {
			$result = $hookmanager->resPrint;
		} else {
			$result .= $hookmanager->resPrint;
		}
		return $result;
	}

	/**
	 *	Return status label
	 *
	 *	@param      int		$mode      	0=Long label, 1=Short label, 2=Picto + Short label, 3=Picto, 4=Picto + Long label, 5=Short label + Picto
	 *	@return     string      		Label
	 */
	public function getLibStatut($mode = 0)
	{
		return $this->LibStatut($this->status, $mode);
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 * Return label of a status
	 *
	 * @param   int		$status		Id statut
	 * @param  	int		$mode       0=long label, 1=short label, 2=Picto + short label, 3=Picto, 4=Picto + long label, 5=Short label + Picto, 6=Long label + Picto
	 * @return  string				Label of status
	 */
	public function LibStatut($status, $mode)
	{
		// phpcs:enable
		global $langs;

		$labelStatus = $langs->transnoentitiesnoconv($this->labelStatus[$status]);
		$labelStatusShort = $langs->transnoentitiesnoconv($this->labelStatusShort[$status]);

		$statusType = 'status'.$status;
		if ($status == self::STATUS_VALIDATED) {
			$statusType = 'status4';
		}
		if ($status == self::STATUS_CLOSED) {
			$statusType = 'status6';
		}
		if ($status == self::STATUS_CANCELED) {
			$statusType = 'status9';
		}

		$signed_label = ' (' . $this->getLibSignedStatus() . ')';
		$status_label = $this->signed_status ? $labelStatus . $signed_label : $labelStatus;
		$status_label_short = $this->signed_status ? $labelStatusShort . $signed_label : $labelStatusShort;

		return dolGetStatus($status_label, $status_label_short, '', $statusType, $mode);
	}

	/**
	 *	Return clickable link of object (with eventually picto)
	 *
	 *	@param      string	    			$option                 Where point the link (0=> main card, 1,2 => shipment, 'nolink'=>No link)
	 *  @param		?array<string,mixed>	$arraydata				Array of data
	 *  @return		string											HTML Code for Kanban thumb.
	 */
	public function getKanbanView($option = '', $arraydata = null)
	{
		global $langs, $conf;

		$selected = (empty($arraydata['selected']) ? 0 : $arraydata['selected']);

		$return = '<div class="box-flex-item box-flex-grow-zero">';
		$return .= '<div class="info-box info-box-sm">';
		$return .= '<div class="info-box-icon bg-infobox-action">';
		$return .= img_picto('', 'order');
		$return .= '</div>';
		$return .= '<div class="info-box-content">';
		$return .= '<span class="info-box-ref inline-block tdoverflowmax150 valignmiddle">' . $this->getNomUrl() . '</span>';
		if ($selected >= 0) {
			$return .= '<input id="cb'.$this->id.'" class="flat checkforselect fright" type="checkbox" name="toselect[]" value="'.$this->id.'"'.($selected ? ' checked="checked"' : '').'>';
		}
		$return .= '<br><div class="info-box-ref tdoverflowmax150">'.$this->thirdparty->getNomUrl(1).'</div>';
		$return .= '<div class="info-box-ref amount">'.price($this->total_ht, 0, $langs, 0, -1, -1, getDolCurrency()).' '.$langs->trans('HT').'</div>';
		$return .= '<div class="info-box-status">'.$this->getLibStatut(3).'</div>';
		$return .= '</div>';
		$return .= '</div>';
		$return .= '</div>';

		return $return;
	}

	/**
	 *  Initialise an instance with random values.
	 *  Used to build previews or test instances.
	 *	id must be 0 if object instance is a specimen.
	 *
	 *  @return int
	 */
	public function initAsSpecimen()
	{
		global $langs;

		$now = dol_now();

		dol_syslog(get_class($this)."::initAsSpecimen");

		// The class is loaded at top of file only when module order is enabled
		require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
		$order = new Commande($this->db);
		$order->initAsSpecimen();

		// Initialise parameters
		$this->id = 0;
		$this->ref = 'SPECIMEN';
		$this->specimen = 1;
		$this->status = self::STATUS_VALIDATED;
		$this->livraison_id = 0;
		$this->date                 = $now;
		$this->date_creation        = $now;
		$this->date_valid           = $now;
		$this->date_delivery        = $now + 24 * 3600;
		$this->date_expedition      = $now + 24 * 3600;

		$this->entrepot_id          = 0;
		$this->fk_delivery_address  = 0;
		$this->socid                = 1;

		$this->commande_id          = 0;
		$this->commande             = $order;

		$this->origin_id = 1;
		$this->origin_type = 'commande';

		$this->note_private = 'Private note';
		$this->note_public = 'Public note';

		$nbp = min(1000, GETPOSTINT('nblines') ? GETPOSTINT('nblines') : 5);	// We can force the nb of lines to test from command line (but not more than 1000)
		$xnbp = 0;
		while ($xnbp < $nbp) {
			$line = new ExpeditionLigne($this->db);
			$line->product_desc = $langs->trans("Description")." ".$xnbp;
			$line->product_label = $langs->trans("Description")." ".$xnbp;
			$line->qty = 10;
			$line->qty_asked = 5;
			$line->qty_shipped = 4;
			$line->fk_product = $this->commande->lines[$xnbp]->fk_product;

			$line->weight = 1.123456;
			$line->weight_units = 0;		// kg

			$line->volume = 2.34567;
			$line->volume_unit = 0;

			$this->lines[] = $line;
			$xnbp++;
		}

		return 1;
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 *	Set delivery date
	 *
	 *	@param      User 	$user        		Object user that modify
	 *	@param      int		$delivery_date		Delivery date
	 *	@return     int         				Return integer <0 if ko, >0 if ok
	 *	@deprecated Use  setDeliveryDate
	 */
	public function set_date_livraison($user, $delivery_date)
	{
		// phpcs:enable
		return $this->setDeliveryDate($user, $delivery_date);
	}

	/**
	 *	Set the planned delivery date
	 *
	 *	@param      User			$user        		Object user that modify
	 *	@param      integer 		$delivery_date     Date of delivery
	 *	@param      int<0,1>		$notrigger			Disable the trigger
	 *	@return     int         						Return integer <0 if KO, >0 if OK
	 */
	public function setDeliveryDate($user, $delivery_date, $notrigger = 0)
	{
		if ($user->hasRight('expedition', 'creer')) {
			$this->db->begin();

			$sql = "UPDATE ".MAIN_DB_PREFIX."expedition";
			$sql .= " SET date_delivery = ".($delivery_date ? "'".$this->db->idate($delivery_date)."'" : 'null');
			$sql .= " WHERE rowid = ".((int) $this->id);

			dol_syslog(get_class($this)."::setDeliveryDate", LOG_DEBUG);
			$resql = $this->db->query($sql);
			if ($resql) {
				$this->date_delivery = $delivery_date;

				if (!$notrigger) {
					// Call trigger
					$result = $this->call_trigger('SHIPPING_MODIFY', $user);
					if ($result < 0) {
						$this->db->rollback();
						return -1;
					}
					// End call triggers
				}

				$this->db->commit();
				return 1;
			} else {
				$this->error = $this->db->error();
				$this->db->rollback();
				return -1;
			}
		} else {
			return -2;
		}
	}

	/**
	 *	Set the shipping date
	 *
	 *	@param      User			$user        		Object user that modify
	 *	@param      integer 		$shipping_date		Date of shipping
	 *	@param      int<0,1>		$notrigger			Disable the trigger
	 *	@return     int         						Return integer <0 if KO, >0 if OK
	 */
	public function setShippingDate($user, $shipping_date, $notrigger = 0)
	{
		if ($user->hasRight('expedition', 'creer')) {
			$this->db->begin();

			$sql = "UPDATE ".MAIN_DB_PREFIX."expedition";
			$sql .= " SET date_expedition = ".($shipping_date ? "'".$this->db->idate($shipping_date)."'" : 'null');
			$sql .= " WHERE rowid = ".((int) $this->id);

			dol_syslog(get_class($this)."::setShippingDate", LOG_DEBUG);
			$resql = $this->db->query($sql);
			if ($resql) {
				$this->date_shipping = $shipping_date;

				if (!$notrigger) {
					// Call trigger
					$result = $this->call_trigger('SHIPPING_MODIFY', $user);
					if ($result < 0) {
						$this->db->rollback();
						return -1;
					}
					// End call triggers
				}

				$this->db->commit();
				return 1;
			} else {
				$this->error = $this->db->error();
				$this->db->rollback();
				return -1;
			}
		} else {
			return -2;
		}
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 *	Fetch deliveries method and return an array. Load array this->meths(rowid=>label).
	 *
	 * 	@return	void
	 */
	public function fetch_delivery_methods()
	{
		// phpcs:enable
		global $langs;
		$this->meths = [];

		$sql = "SELECT em.rowid, em.code, em.libelle as label";
		$sql .= " FROM ".MAIN_DB_PREFIX."c_shipment_mode as em";
		$sql .= " WHERE em.active = 1";
		$sql .= " ORDER BY em.libelle ASC";

		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$label = $langs->trans('SendingMethod'.$obj->code);
				$this->meths[(int) $obj->rowid] = ($label != 'SendingMethod'.$obj->code ? $label : $obj->label);
			}
		}
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps
	/**
	 *  Fetch all deliveries method and return an array. Load array this->listmeths.
	 *
	 *  @param  int      $id     only this carrier, all if none
	 *  @return void
	 */
	public function list_delivery_methods($id = 0)
	{
		// phpcs:enable
		global $langs;

		$this->listmeths = [];
		$i = 0;

		$sql = "SELECT em.rowid, em.code, em.libelle as label, em.description, em.tracking, em.active";
		$sql .= " FROM ".MAIN_DB_PREFIX."c_shipment_mode as em";
		if (!empty($id)) {
			$sql .= " WHERE em.rowid=".((int) $id);
		}

		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$label = $langs->trans('SendingMethod'.$obj->code);
				$this->listmeths[$i] = [
					'rowid' => (int) $obj->rowid,
					'code' => $obj->code,
					'libelle' => ($label != 'SendingMethod'.$obj->code ? $label : $obj->label),
					'description' => $obj->description,
					'tracking' => $obj->tracking,
					'active' => (int) $obj->active,
				];
				$i++;
			}
		}
	}

	/**
	 * Forge an set tracking url
	 *
	 * @param	string	$value		Value
	 * @return	void
	 */
	public function getUrlTrackingStatus($value = '')
	{
		$tracking = '';
		if (!empty($this->shipping_method_id)) {
			$sql = "SELECT em.code, em.tracking";
			$sql .= " FROM ".MAIN_DB_PREFIX."c_shipment_mode as em";
			$sql .= " WHERE em.rowid = ".((int) $this->shipping_method_id);

			$resql = $this->db->query($sql);
			if ($resql) {
				if ($obj = $this->db->fetch_object($resql)) {
					$tracking = (string) $obj->tracking;
				}
			}
		}

		if (!empty($tracking) && !empty($value)) {
			$url = str_replace('{TRACKID}', $value, $tracking);
			$this->tracking_url = sprintf('<a target="_blank" rel="noopener noreferrer" href="%s">%s</a>', $url, $value);
		} else {
			$this->tracking_url = $value;
		}
	}

	/**
	 *	Classify the shipping as closed (this records also the stock movement)
	 *
	 *	@return     int     Return integer <0 if KO, >0 if OK
	 */
	public function setClosed()
	{
		global $langs, $user;

		$error = 0;

		// Protection. This avoid to move stock later when we should not
		if ($this->status == self::STATUS_CLOSED) {
			return 0;
		}

		// We need to validate shipping before closing it
		if ($this->status == self::STATUS_DRAFT) {
			$this->valid($user);
		}

		$this->db->begin();

		$sql = "UPDATE ".MAIN_DB_PREFIX."expedition SET fk_statut = ".self::STATUS_CLOSED;
		if (empty($this->date_shipping)) {		// Date of real shipment was not yet set, we force it on closing
			$sql .= ", date_expedition = '".$this->db->escape($this->db->idate(dol_now()))."'";
		}
		$sql .= " WHERE rowid = ".((int) $this->id)." AND fk_statut > 0";
		$sql .= " AND fk_statut <> ".self::STATUS_CLOSED;

		$resql = $this->db->query($sql);
		if ($resql && $this->db->affected_rows($resql) <= 0) {
			// The shipment is not validated (draft, canceled or already closed): nothing to close and no stock must be moved.
			// Return 0 (nothing done) as when it is already closed, so the workflow closing the shipments of an invoice is not stopped by a draft one.
			$this->db->rollback();
			dol_syslog(get_class($this)."::setClosed shipment ".$this->id." is not validated, nothing done", LOG_WARNING);
			return 0;
		}
		if ($resql) {
			// Set order billed if 100% of order is shipped (qty in shipment lines match qty in order lines)
			if ($this->origin_type == 'commande' && $this->origin_id > 0) {
				$order = new Commande($this->db);
				$order->fetch($this->origin_id);

				$order->loadExpeditions(self::STATUS_CLOSED); // Fill $order->expeditions = array(orderlineid => qty)

				$shipments_match_order = 1;
				foreach ($order->lines as $line) {
					$lineid = $line->id;
					$qty = $line->qty;
					$expQty = isset($order->expeditions[$lineid]) ? $order->expeditions[$lineid] : 0;
					if (($line->product_type == 0 || getDolGlobalString('STOCK_SUPPORTS_SERVICES')) && $expQty != $qty) {
						$shipments_match_order = 0;
						$text = 'Qty for order line id '.$lineid.' is '.$qty.'. However in the shipments with status Expedition::STATUS_CLOSED='.self::STATUS_CLOSED.' we have qty = '.$expQty.', so we can t close order';
						dol_syslog($text);
						break;
					}
				}
				if ($shipments_match_order) {
					dol_syslog("Qty for the ".count($order->lines)." lines of the origin order is same than qty for lines in the shipment we close (shipments_match_order is true), with new status Expedition::STATUS_CLOSED=".self::STATUS_CLOSED.', so we close order');
					// We close the order
					$order->cloture($user, 0, 0);		// 0 = do not check the close permission: this is an automatic action of the shipment closing. Note this may also create an invoice if module workflow ask it
				}
			}

			$this->statut = self::STATUS_CLOSED;	// Will be revert to STATUS_VALIDATED at end if there is a rollback
			$this->status = self::STATUS_CLOSED;	// Will be revert to STATUS_VALIDATED at end if there is a rollback

			// If stock increment is done on closing
			if (isModEnabled('stock') && getDolGlobalString('STOCK_CALCULATE_ON_SHIPMENT_CLOSE')) {
				$result = $this->manageStockMvtOnEvt($user);

				if ($result < 0) {
					$error++;
				}
			}

			// Call trigger
			if (!$error) {
				$result = $this->call_trigger('SHIPPING_CLOSED', $user);
				if ($result < 0) {
					$error++;
				}
			}
		} else {
			dol_print_error($this->db);
			$error++;
		}

		if (!$error) {
			$this->db->commit();
			return 1;
		} else {
			$this->statut = self::STATUS_VALIDATED;
			$this->status = self::STATUS_VALIDATED;

			$this->db->rollback();
			return -1;
		}
	}

	/**
	 * Check whether a stock movement was recorded for a given product/warehouse at shipment validation.
	 *
	 * @param	int		$productId		Product id
	 * @param	int		$warehouseId	Warehouse id
	 * @return	bool					True if a movement exists
	 */
	private function hasShippingMovement($productId, $warehouseId)
	{
		$sql = "SELECT sm.rowid FROM ".MAIN_DB_PREFIX."stock_mouvement sm";
		$sql .= " WHERE sm.fk_origin = ".(int) $this->id." AND sm.origintype = 'shipping'";
		$sql .= " AND sm.fk_product = ".(int) $productId;
		$sql .= " AND sm.fk_entrepot = ".(int) $warehouseId;
		$sql .= " LIMIT 1";
		$resql = $this->db->query($sql);
		return ($resql && $this->db->num_rows($resql) > 0);
	}

	/**
	 * Manage Stock MVt onb Close or valid Shipment
	 *
	 * @param      	User 	$user        		Object user that modify
	 * @param		string	$labelmovement		Label of movement
	 * @param		bool	$reverse			If true, reverse the movement (re-increment stock instead of decrementing it)
	 * @return     	int     					Return integer <0 if KO, >0 if OK
	 * @throws Exception
	 */
	private function manageStockMvtOnEvt($user, $labelmovement = 'ShipmentClassifyClosedInDolibarr', $reverse = false)
	{
		global $langs;

		$error = 0;

		require_once DOL_DOCUMENT_ROOT . '/product/stock/class/mouvementstock.class.php';

		$langs->load("agenda");

		// Label is stored into llx_stock_mouvement.label, so it must not be HTML encoded
		$labelmvt = $langs->transnoentitiesnoconv($labelmovement, $this->ref);

		// Loop on each product line to add a stock movement
		$sql = "SELECT";
		$sql .= " ed.rowid as edid, ed.fk_product, ed.qty, ed.fk_entrepot";
		$sql .= ", cd.rowid as cdid";
		$sql .= ", cd.subprice";
		$sql .= ", edb.rowid as edbrowid, edb.eatby, edb.sellby, edb.batch, edb.qty as edbqty, edb.fk_origin_stock";
		$sql .= ", e.ref";
		$sql .= " FROM " . $this->db->prefix() . "expeditiondet as ed";
		$sql .= " LEFT JOIN " . $this->db->prefix() . "commandedet as cd ON cd.rowid = ed.fk_elementdet";
		$sql .= " LEFT JOIN " . $this->db->prefix() . "expeditiondet_batch as edb on edb.fk_expeditiondet = ed.rowid";
		$sql .= " INNER JOIN " . $this->db->prefix() . "expedition as e ON ed.fk_expedition = e.rowid";
		$sql .= " WHERE ed.fk_expedition = " . ((int) $this->id);
		//$sql .= " AND cd.rowid = ed.fk_elementdet";

		dol_syslog(get_class($this) . "::valid select details", LOG_DEBUG);
		$resql = $this->db->query($sql);
		if ($resql) {
			$cpt = $this->db->num_rows($resql);
			for ($i = 0; $i < $cpt; $i++) {
				$obj = $this->db->fetch_object($resql);
				if (empty($obj->edbrowid)) {
					$qty = $obj->qty;
				} else {
					$qty = $obj->edbqty;
				}
				if ($qty <= 0 || ($qty < 0 && !getDolGlobalInt('SHIPMENT_ALLOW_NEGATIVE_QTY'))) {
					continue;
				}
				dol_syslog(get_class($this) . "::valid movement index " . $i . " ed.rowid=" . $obj->edid . " edb.rowid=" . $obj->edbrowid);

				// livraison() decrements stock by the quantity it is given, so a negated quantity re-increments
				// stock instead. Used to reverse the movement created at validation, e.g. when a shipment is
				// set back to draft, so a later re-validation does not create a duplicate stock movement.
				$qtytouse = $reverse ? -$qty : $qty;

				$mouvS = new MouvementStock($this->db);
				$mouvS->origin = &$this;
				$mouvS->setOrigin($this->element, $this->id, $obj->cdid, $obj->edid);

				if (empty($obj->edbrowid)) {
					// line without batch detail

					// We decrement stock of product (and sub-products) -> update table llx_product_stock (key of this table is fk_product+fk_entrepot) and add a movement record
					$result = $mouvS->livraison($user, $obj->fk_product, $obj->fk_entrepot, $qtytouse, $obj->subprice, $labelmvt);
					if ($result < 0) {
						$this->setErrorsFromObject($mouvS);
						$error++;
						break;
					}
				} else {
					// line with batch detail

					// We decrement stock of product (and sub-products) -> update table llx_product_stock (key of this table is fk_product+fk_entrepot) and add a movement record
					// When reversing, the stock is added back: the dates are not given so those of the lot are used (the copy on the line may be outdated)
					$result = $mouvS->livraison($user, $obj->fk_product, $obj->fk_entrepot, $qtytouse, $obj->subprice, $labelmvt, '', $reverse ? '' : $this->db->jdate($obj->eatby), $reverse ? '' : $this->db->jdate($obj->sellby), $obj->batch, $obj->fk_origin_stock);
					if ($result < 0) {
						$this->setErrorsFromObject($mouvS);
						$error++;
						break;
					}
				}

				// If some stock lines are now 0, we can remove entry into llx_product_stock, but only if there is no child lines into llx_product_batch (detail of batch, because we can imagine
				// having a lot1/qty=X and lot2/qty=-X, so 0 but we must not loose repartition of different lot.
				$sqldelete = "DELETE FROM ".$this->db->prefix()."product_stock WHERE reel = 0 AND rowid NOT IN (SELECT fk_product_stock FROM ".$this->db->prefix()."product_batch as pb)";
				$resqldelete = $this->db->query($sqldelete);
				// The NOT IN clause already excludes the rows still referenced by product_batch (the only child FK on
				// product_stock), so this DELETE can not fail on a child constraint. Any failure is a real error, in
				// particular a deadlock (1213) that rolls back the whole transaction including the stock movements just
				// recorded; if we swallowed it, the caller would commit an empty transaction and report a success while
				// the movements were lost.
				if (!$resqldelete) {
					$this->error = $this->db->lasterror();
					$this->errors[] = $this->db->lasterror();
					$error++;
					break;
				}
			}
		} else {
			$this->error = $this->db->lasterror();
			$this->errors[] = $this->db->lasterror();
			$error++;
		}

		if (!$error) {
			return 1;
		} else {
			return -1;
		}
	}

	/**
	 *	Classify the shipping as invoiced (used for example by trigger when WORKFLOW_SHIPPING_CLASSIFY_BILLED_INVOICE is on)
	 *
	 *	@return     int     Return integer <0 if ko, >0 if ok
	 */
	public function setBilled()
	{
		global $user;
		$error = 0;

		$this->db->begin();

		$sql = 'UPDATE '.MAIN_DB_PREFIX.'expedition SET billed = 1';
		$sql .= " WHERE rowid = ".((int) $this->id).' AND fk_statut > 0';

		$resql = $this->db->query($sql);
		if ($resql) {
			$this->billed = 1;

			// Call trigger
			$result = $this->call_trigger('SHIPPING_BILLED', $user);
			if ($result < 0) {
				$this->billed = 0;
				$error++;
			}
		} else {
			$error++;
			$this->errors[] = $this->db->lasterror;
		}

		if (empty($error)) {
			$this->db->commit();
			return 1;
		} else {
			$this->db->rollback();
			return -1;
		}
	}

	/**
	 *	Set draft status
	 *
	 *	@param	User	$user			Object user that modify
	 *  @param	int		$notrigger		1=Does not execute triggers, 0=Execute triggers
	 *	@return	int						Return integer <0 if KO, >0 if OK
	 */
	public function setDraft($user, $notrigger = 0)
	{
		global $langs;

		// Protection
		if ($this->status <= self::STATUS_DRAFT) {
			return 0;
		}
		// Only a validated shipment can go back to draft. A closed one must be reopened first, so that the stock
		// decreased on closing (STOCK_CALCULATE_ON_SHIPMENT_CLOSE) is restored.
		if ($this->status != self::STATUS_VALIDATED) {
			$langs->load("sendings");
			$this->error = $langs->trans("StatusOfRefMustBe", $this->ref, $langs->transnoentitiesnoconv("StatusSendingValidatedShort"));
			$this->errors[] = $this->error;
			return -1;
		}

		$this->db->begin();

		$error = 0;

		// If stock was decremented on shipment validation, reverse it now, before going back to draft, so that
		// a later re-validation does not create a duplicate stock movement (see setStatusCommon() below, which
		// does not know about this class' stock logic and only updates the status).
		if (isModEnabled('stock') && getDolGlobalString('STOCK_CALCULATE_ON_SHIPMENT')) {
			require_once DOL_DOCUMENT_ROOT.'/product/stock/class/mouvementstock.class.php';

			$langs->load("agenda");

			$result = $this->manageStockMvtOnEvt($user, "ShipmentBackToDraftInDolibarr", true);
			if ($result < 0) {
				$error++;
			}
		}

		if (!$error) {
			$result = $this->setStatusCommon($user, self::STATUS_DRAFT, $notrigger, 'SHIPMENT_UNVALIDATE');
			if ($result < 0) {
				$error++;
			}
		}

		if (!$error) {
			$this->db->commit();
			return 1;
		} else {
			$this->db->rollback();
			return -1;
		}
	}

	/**
	 *	Classify the shipping as validated/opened
	 *
	 *	@return     int     Return integer <0 if KO, 0 if already open, >0 if OK
	 */
	public function reOpen()
	{
		global $langs, $user;

		$error = 0;

		// Protection. This avoid to move stock later when we should not
		if ($this->status == self::STATUS_VALIDATED) {
			return 0;
		}

		$this->db->begin();

		$oldbilled = $this->billed;

		$sql = 'UPDATE '.MAIN_DB_PREFIX.'expedition SET fk_statut = 1';
		$sql .= " WHERE rowid = ".((int) $this->id).' AND fk_statut = '.self::STATUS_CLOSED;

		$resql = $this->db->query($sql);
		if ($resql && $this->db->affected_rows($resql) <= 0) {
			// The shipment is not closed (draft or canceled), so no stock must be moved
			$this->db->rollback();
			$langs->load("sendings");
			$this->error = $langs->trans("StatusOfRefMustBe", $this->ref, $langs->transnoentitiesnoconv("StatusSendingProcessedShort"));
			$this->errors[] = $this->error;
			return -1;
		}
		if ($resql) {
			$this->statut = self::STATUS_VALIDATED;
			$this->status = self::STATUS_VALIDATED;
			$this->billed = 0;

			// If stock increment is done on closing
			if (isModEnabled('stock') && getDolGlobalString('STOCK_CALCULATE_ON_SHIPMENT_CLOSE')) {
				require_once DOL_DOCUMENT_ROOT.'/product/stock/class/mouvementstock.class.php';

				$langs->load("agenda");

				// Loop on each product line to add a stock movement
				// Lines are selected like in manageStockMvtOnEvt(), so reopening restores exactly what closing removed,
				// including lines with no source order line (standalone shipment, SHIPMENT_STANDALONE)
				$sql = "SELECT ed.fk_product, cd.subprice,";
				$sql .= " ed.rowid, ed.qty, ed.fk_entrepot,";
				$sql .= " edb.rowid as edbrowid, edb.eatby, edb.sellby, edb.batch, edb.qty as edbqty, edb.fk_origin_stock";
				$sql .= " FROM ".MAIN_DB_PREFIX."expeditiondet as ed";
				$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."commandedet as cd ON cd.rowid = ed.fk_elementdet";
				$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."expeditiondet_batch as edb on edb.fk_expeditiondet = ed.rowid";
				$sql .= " WHERE ed.fk_expedition = ".((int) $this->id);

				dol_syslog(get_class($this)."::valid select details", LOG_DEBUG);
				$resql = $this->db->query($sql);
				if ($resql) {
					$cpt = $this->db->num_rows($resql);
					for ($i = 0; $i < $cpt; $i++) {
						$obj = $this->db->fetch_object($resql);
						if (empty($obj->edbrowid)) {
							$qty = $obj->qty;
						} else {
							$qty = $obj->edbqty;
						}
						if ($qty <= 0) {
							continue;
						}
						dol_syslog(get_class($this)."::reopen expedition movement index ".$i." ed.rowid=".$obj->rowid." edb.rowid=".$obj->edbrowid);

						//var_dump($this->lines[$i]);
						$mouvS = new MouvementStock($this->db);
						$mouvS->origin = &$this;
						$mouvS->setOrigin($this->element, $this->id);

						if (empty($obj->edbrowid)) {
							// line without batch detail

							// We decrement stock of product (and sub-products) -> update table llx_product_stock (key of this table is fk_product+fk_entrepot) and add a movement record
							$result = $mouvS->livraison($user, $obj->fk_product, $obj->fk_entrepot, -$qty, $obj->subprice, $langs->transnoentitiesnoconv("ShipmentUnClassifyCloseddInDolibarr", $this->ref));
							if ($result < 0) {
								$this->setErrorsFromObject($mouvS);
								$error++;
								break;
							}
						} else {
							// line with batch detail

							// We decrement stock of product (and sub-products) -> update table llx_product_stock (key of this table is fk_product+fk_entrepot) and add a movement record
							$result = $mouvS->livraison($user, $obj->fk_product, $obj->fk_entrepot, -$qty, $obj->subprice, $langs->transnoentitiesnoconv("ShipmentUnClassifyCloseddInDolibarr", $this->ref), '', '', '', $obj->batch, $obj->fk_origin_stock); // Dates are not given: those of the lot are used (the copy on the line may be outdated)
							if ($result < 0) {
								$this->setErrorsFromObject($mouvS);
								$error++;
								break;
							}
						}
					}
				} else {
					$this->error = $this->db->lasterror();
					$error++;
				}
			}

			if (!$error) {
				// Call trigger
				$result = $this->call_trigger('SHIPPING_REOPEN', $user);
				if ($result < 0) {
					$error++;
				}
			}
		} else {
			$error++;
			$this->errors[] = $this->db->lasterror();
		}

		if (!$error) {
			$this->db->commit();
			return 1;
		} else {
			$this->statut = self::STATUS_CLOSED;
			$this->status = self::STATUS_CLOSED;
			$this->billed = $oldbilled;
			$this->db->rollback();
			return -1;
		}
	}

	/**
	 *  Create a document onto disk according to template module.
	 *
	 *  @param	    string		$modele			Force the model to using ('' to not force)
	 *  @param		Translate	$outputlangs	object lang to use for translations
	 *  @param      int			$hidedetails    Hide details of lines
	 *  @param      int			$hidedesc       Hide description
	 *  @param      int			$hideref        Hide ref
	 *  @param      ?array<string,mixed>	$moreparams     Array to provide more information
	 *  @return     int         				0 if KO, 1 if OK
	 */
	public function generateDocument($modele, $outputlangs, $hidedetails = 0, $hidedesc = 0, $hideref = 0, $moreparams = null)
	{
		$outputlangs->load("products");

		if (!dol_strlen($modele)) {
			$modele = 'espadon';

			if (!empty($this->model_pdf)) {
				$modele = $this->model_pdf;
			} elseif (getDolGlobalString('EXPEDITION_ADDON_PDF')) {
				$modele = getDolGlobalString('EXPEDITION_ADDON_PDF');
			}
		}

		$modelpath = "core/modules/expedition/doc/";

		$this->fetch_origin();

		return $this->commonGenerateDocument($modelpath, $modele, $outputlangs, $hidedetails, $hidedesc, $hideref, $moreparams);
	}

	/**
	 * Function used to replace a thirdparty id with another one.
	 *
	 * @param 	DoliDB 	$dbs 		Database handler, because function is static we name it $dbs not $db to avoid breaking coding test
	 * @param 	int 	$origin_id 	Old thirdparty id
	 * @param 	int 	$dest_id 	New thirdparty id
	 * @return 	bool
	 */
	public static function replaceThirdparty(DoliDB $dbs, $origin_id, $dest_id)
	{
		$tables = array(
			'expedition'
		);

		return CommonObject::commonReplaceThirdparty($dbs, $origin_id, $dest_id, $tables);
	}

	/**
	 * Function used to replace a product id with another one.
	 *
	 * @param 	DoliDB 	$dbs 		Database handler, because function is static we name it $dbs not $db to avoid breaking coding test
	 * @param 	int 	$origin_id 	Old product id
	 * @param 	int 	$dest_id 	New product id
	 * @return 	bool
	 */
	public static function replaceProduct(DoliDB $dbs, $origin_id, $dest_id)
	{
		$tables = array(
			'expeditiondet'
		);

		return CommonObject::commonReplaceProduct($dbs, $origin_id, $dest_id, $tables);
	}
}
