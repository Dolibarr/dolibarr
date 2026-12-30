<?php
/* Copyright (C) 2026 CMFP MATIK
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
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */
/**
 *	\file       htdocs/core/boxes/box_top_customers_turnover.php
 *	\ingroup    invoices
 *	\brief      Box to show the customers with the highest turnover of the current fiscal year
 */
include_once DOL_DOCUMENT_ROOT.'/core/boxes/modules_boxes.php';


/**
 * Class to manage the box to show the customers with the highest turnover
 */
class box_top_customers_turnover extends ModeleBoxes
{
	const MAX_LINES = 10;	// A ranking must stay short, even if the user shows more lines in the other boxes

	public $boxcode  = "topcustomersturnover";
	public $boximg   = "object_company";
	public $boxlabel = "BoxTopCustomersTurnover";
	public $depends  = array("facture");


	/**
	 *  Constructor
	 *
	 *  @param	DoliDB	$db			Database handler
	 *  @param	string	$param		More parameters
	 */
	public function __construct($db, $param = '')  // @phpstan-ignore constructor.unusedParameter
	{
		global $user;

		$this->db = $db;

		$this->hidden = !$user->hasRight('facture', 'lire') || !$user->hasRight('societe', 'lire');
	}

	/**
	 *  Load data into info_box_contents array to show array later.
	 *
	 *  @param	int		$max        Maximum number of records to load
	 *  @return	void
	 */
	public function loadBox($max = 5)
	{
		global $user, $langs;

		$this->max = min($max, self::MAX_LINES);

		$langs->loadLangs(array("boxes", "bills"));

		// Current fiscal year
		$startmonth = getDolGlobalString('GRAPH_USE_FISCAL_YEAR') ? getDolGlobalInt('SOCIETE_FISCAL_MONTH_START', 1) : 1;
		$nowarray = dol_getdate(dol_now(), true);
		$startyear = $nowarray['year'] - (($nowarray['mon'] < $startmonth) ? 1 : 0);
		$datestart = dol_mktime(0, 0, 0, $startmonth, 1, $startyear, 'tzserver');
		$dateend = dol_mktime(0, 0, 0, $startmonth, 1, $startyear + 1, 'tzserver');
		$period = ($startmonth != 1) ? $startyear.'/'.($startyear + 1) : (string) $startyear;

		$text = $langs->trans("BoxTitleTopCustomersTurnover", $period);
		$this->info_box_head = array('text' => $text, 'limit' => dol_strlen($text), 'nbcol' => 3);

		if (!$user->hasRight('facture', 'lire') || !$user->hasRight('societe', 'lire')) {
			$this->info_box_contents[0][0] = array(
				'td' => 'class="nohover left" colspan="3"',
				'text' => '<span class="opacitymedium">'.$langs->trans("ReadPermissionNotAllowed").'</span>'
			);
			return;
		}

		// Draft (0) and abandoned (3) invoices are not part of the turnover, credit notes are deducted
		$sqlwhere = " WHERE f.entity IN (".getEntity('invoice').")";
		$sqlwhere .= " AND f.fk_statut IN (1, 2)";
		if (getDolGlobalString('FACTURE_DEPOSITS_ARE_JUST_PAYMENTS')) {
			$sqlwhere .= " AND f.type IN (0,1,2,5)";
		} else {
			$sqlwhere .= " AND f.type IN (0,1,2,3,5)";
		}
		$sqlwhere .= " AND f.datef >= '".$this->db->idate($datestart)."' AND f.datef < '".$this->db->idate($dateend)."'";
		if ($user->socid) {
			$sqlwhere .= " AND f.fk_soc = ".((int) $user->socid);
		} elseif (!$user->hasRight('societe', 'client', 'voir')) {
			$sqlwhere .= " AND EXISTS (SELECT sc.fk_soc FROM ".MAIN_DB_PREFIX."societe_commerciaux as sc WHERE sc.fk_soc = f.fk_soc AND sc.fk_user = ".((int) $user->id).")";
		}

		dol_syslog(get_class($this)."::loadBox", LOG_DEBUG);

		// Turnover of all customers, to get the share of each one
		$total = 0;
		$resql = $this->db->query("SELECT SUM(f.total_ht) as total FROM ".MAIN_DB_PREFIX."facture as f".$sqlwhere);
		if ($resql) {
			$obj = $this->db->fetch_object($resql);
			$total = (float) $obj->total;
			$this->db->free($resql);

			$sql = "SELECT s.rowid, s.nom as name, s.code_client, s.client, s.logo, s.email, s.entity, s.status, SUM(f.total_ht) as turnover";
			$sql .= " FROM ".MAIN_DB_PREFIX."facture as f INNER JOIN ".MAIN_DB_PREFIX."societe as s ON s.rowid = f.fk_soc";
			$sql .= $sqlwhere;
			$sql .= " GROUP BY s.rowid, s.nom, s.code_client, s.client, s.logo, s.email, s.entity, s.status";
			$sql .= " HAVING SUM(f.total_ht) > 0";
			$sql .= $this->db->order("turnover,s.nom", "DESC,ASC");
			$sql .= $this->db->plimit($this->max, 0);
			$resql = $this->db->query($sql);
		}
		if (!$resql) {
			$this->info_box_contents[0][0] = array('td' => 'class="nohover left" colspan="3"', 'maxlength' => 500, 'text' => $this->db->lasterror());
			return;
		}

		include_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';

		$line = 0;
		$subtotal = 0;
		while ($obj = $this->db->fetch_object($resql)) {
			$thirdpartystatic = new Societe($this->db);
			$thirdpartystatic->id = $obj->rowid;
			$thirdpartystatic->name = $obj->name;
			$thirdpartystatic->code_client = $obj->code_client;
			$thirdpartystatic->client = $obj->client;
			$thirdpartystatic->logo = $obj->logo;
			$thirdpartystatic->email = $obj->email;
			$thirdpartystatic->entity = $obj->entity;
			$thirdpartystatic->status = $obj->status;

			$this->addTurnoverLine($line, $thirdpartystatic->getNomUrl(1, 'customer', 44), (float) $obj->turnover, $total);
			$subtotal += (float) $obj->turnover;
			$line++;
		}
		$this->db->free($resql);

		if ($line == 0) {
			$this->info_box_contents[0][0] = array(
				'td' => 'class="nohover center" colspan="3"',
				'text' => '<span class="opacitymedium">'.$langs->trans("NoRecordedInvoices").'</span>'
			);
			return;
		}

		$this->addTurnoverLine($line, $langs->trans("BoxTotalOfTopCustomers", $line), $subtotal, $total, true);
	}

	/**
	 *  Add a line with a label, a turnover and its share of the total turnover
	 *
	 *  @param	int			$line		Line number
	 *  @param	string		$label		Label (HTML)
	 *  @param	float		$amount		Turnover excluding tax
	 *  @param	float		$total		Turnover excluding tax of all customers
	 *  @param	bool		$istotal	True for the line of total
	 *  @return	void
	 */
	private function addTurnoverLine($line, $label, $amount, $total, $istotal = false)
	{
		global $conf, $langs;

		$css = $istotal ? ' liste_total' : '';
		$this->info_box_contents[$line][] = array(
			'tr' => $istotal ? 'class="liste_total"' : 'class="oddeven"',
			'td' => 'class="tdoverflowmax150 maxwidth150onsmartphone'.$css.'"',
			'text' => $label,
			'asis' => 1
		);
		$this->info_box_contents[$line][] = array(
			'td' => 'class="right nowraponall amount'.$css.'"',
			'text' => price(price2num($amount, 'MT'), 0, $langs, 0, -1, -1, $conf->currency)
		);
		$this->info_box_contents[$line][] = array(
			'td' => 'class="right nowraponall'.$css.'" title="'.dolPrintHTMLForAttribute($langs->trans("BoxShareOfTurnover")).'"',
			'text' => ($total > 0) ? price(round(100 * $amount / $total, 1), 0, $langs, 0, 0, 1).'%' : ''
		);
	}

	/**
	 *	Method to show box
	 *
	 *	@param	?array<array{text?:string,sublink?:string,subtext?:string,subpicto?:?string,picto?:string,nbcol?:int,limit?:int,subclass?:string,graph?:int<0,1>,target?:string}>   $head       Array with properties of box title
	 *	@param	?array<array{tr?:string,td?:string,target?:string,text?:string,text2?:string,textnoformat?:string,tooltip?:string,logo?:string,url?:string,maxlength?:int,asis?:int<0,1>}>   $contents   Array with properties of box lines
	 *	@param	int<0,1>	$nooutput	No print, only return string
	 *	@return	string
	 */
	public function showBox($head = null, $contents = null, $nooutput = 0)
	{
		return parent::showBox($this->info_box_head, $this->info_box_contents, $nooutput);
	}
}
