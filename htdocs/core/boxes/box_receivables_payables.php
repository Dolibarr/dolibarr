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
 *	\file       htdocs/core/boxes/box_receivables_payables.php
 *	\ingroup    invoices
 *	\brief      Box to show the remaining amounts to collect and to pay, split by number of days late
 */
include_once DOL_DOCUMENT_ROOT.'/core/boxes/modules_boxes.php';


/**
 * Class to manage the box to show the amounts to collect and to pay
 */
class box_receivables_payables extends ModeleBoxes
{
	public $boxcode  = "receivablespayables";
	public $boximg   = "object_bill";
	public $boxlabel = "BoxReceivablesPayables";
	public $depends  = array("facture");

	public $widgettype = 'graph';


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

		$this->hidden = !$user->hasRight('facture', 'lire') && !$user->hasRight('fournisseur', 'facture', 'lire');
	}

	/**
	 *  Split remaining amounts by number of days late
	 *
	 *  @param	array<int,array{remain:float,limit:int}>	$lines		Remaining amount and due date (timestamp) of each invoice
	 *  @param	int											$today		Today at midnight (timestamp)
	 *  @return	array<int,float>										0=Not late, 1=1 to 30 days, 2=31 to 60 days, 3=More than 60 days, 4=Credits (negative)
	 */
	public static function splitByDelay($lines, $today)
	{
		$result = array(0 => 0.0, 1 => 0.0, 2 => 0.0, 3 => 0.0, 4 => 0.0);

		foreach ($lines as $line) {
			$dayslate = (int) round(($today - $line['limit']) / 86400);	// round() because a day may last 23 or 25 hours

			if ($line['remain'] < 0) {
				$key = 4;	// Kept apart, otherwise a credit would hide a late invoice
			} elseif ($dayslate <= 0) {
				$key = 0;
			} elseif ($dayslate <= 30) {
				$key = 1;
			} elseif ($dayslate <= 60) {
				$key = 2;
			} else {
				$key = 3;
			}
			$result[$key] += $line['remain'];
		}

		return $result;
	}

	/**
	 *  Load validated and unpaid invoices with their remaining amount, computed like CommonInvoice::getRemainToPay()
	 *
	 *  @param	bool	$supplier								True for vendor invoices, false for customer invoices
	 *  @return	?array<int,array{remain:float,limit:int}>		Lines for splitByDelay(), null if SQL error
	 */
	private function fetchUnpaid($supplier)
	{
		global $user;

		if ($supplier) {
			$sqlpaid = "SELECT SUM(p.amount) FROM ".MAIN_DB_PREFIX."paiementfourn_facturefourn as p WHERE p.fk_facturefourn = f.rowid";
			$sqldiscount = "SELECT SUM(rc.amount_ttc) FROM ".MAIN_DB_PREFIX."societe_remise_except as rc WHERE rc.fk_invoice_supplier = f.rowid AND rc.fk_invoice_supplier_source IS NOT NULL";
		} else {
			$sqlpaid = "SELECT SUM(p.amount) FROM ".MAIN_DB_PREFIX."paiement_facture as p WHERE p.fk_facture = f.rowid";
			$sqldiscount = "SELECT SUM(rc.amount_ttc) FROM ".MAIN_DB_PREFIX."societe_remise_except as rc WHERE rc.fk_facture = f.rowid AND rc.fk_facture_source IS NOT NULL";
		}

		$sql = "SELECT f.rowid, f.datef, f.date_lim_reglement as datelimit, f.total_ttc,";
		$sql .= " (".$sqlpaid.") as paid, (".$sqldiscount.") as discounted";
		$sql .= " FROM ".MAIN_DB_PREFIX.($supplier ? "facture_fourn" : "facture")." as f";
		$sql .= " WHERE f.entity IN (".getEntity($supplier ? 'supplier_invoice' : 'invoice').")";
		$sql .= " AND f.fk_statut = 1 AND f.paye = 0";
		if ($user->socid) {
			$sql .= " AND f.fk_soc = ".((int) $user->socid);
		} elseif (!$user->hasRight('societe', 'client', 'voir')) {
			$sql .= " AND EXISTS (SELECT sc.fk_soc FROM ".MAIN_DB_PREFIX."societe_commerciaux as sc WHERE sc.fk_soc = f.fk_soc AND sc.fk_user = ".((int) $user->id).")";
		}

		dol_syslog(get_class($this)."::fetchUnpaid", LOG_DEBUG);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return null;
		}

		$lines = array();
		while ($obj = $this->db->fetch_object($resql)) {
			$remain = (float) price2num($obj->total_ttc - $obj->paid - $obj->discounted, 'MT');
			if ($remain != 0) {
				$lines[] = array('remain' => $remain, 'limit' => (int) $this->db->jdate($obj->datelimit ? $obj->datelimit : $obj->datef));
			}
		}
		$this->db->free($resql);

		return $lines;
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

		$this->max = $max;

		$langs->loadLangs(array("boxes", "bills"));

		$text = $langs->trans("BoxReceivablesPayables");
		$this->info_box_head = array(
			'text' => $text,
			'limit' => dol_strlen($text),
			'graph' => 1
		);

		// Columns allowed for the user
		$columns = array();
		if ($user->hasRight('facture', 'lire')) {
			$columns[] = array('label' => 'BoxAmountToCollect', 'supplier' => false, 'url' => DOL_URL_ROOT.'/compta/facture/list.php?search_status=1');
		}
		if ($user->hasRight('fournisseur', 'facture', 'lire')) {
			$columns[] = array('label' => 'BoxAmountToPay', 'supplier' => true, 'url' => DOL_URL_ROOT.'/fourn/facture/list.php?search_status=1');
		}
		if (empty($columns)) {
			$this->info_box_contents[0][0] = array(
				'td' => 'class="nohover left"',
				'text' => '<span class="opacitymedium">'.$langs->trans("ReadPermissionNotAllowed").'</span>'
			);
			return;
		}
		$nbcol = count($columns) + 1;
		$this->info_box_head['nbcol'] = $nbcol;

		$nowarray = dol_getdate(dol_now(), true);
		$today = dol_mktime(0, 0, 0, $nowarray['mon'], $nowarray['mday'], $nowarray['year'], 'tzserver');

		$legend = array();
		$amounts = array();
		$hasdata = false;
		$hascredit = false;
		foreach ($columns as $key => $column) {
			$lines = $this->fetchUnpaid($column['supplier']);
			if ($lines === null) {
				$this->info_box_contents[0][0] = array('td' => 'class="nohover left" colspan="'.$nbcol.'"', 'maxlength' => 500, 'text' => $this->error);
				return;
			}
			$amounts[$key] = self::splitByDelay($lines, $today);
			$hasdata = $hasdata || count($lines) > 0;
			$hascredit = $hascredit || $amounts[$key][4] < 0;
			$legend[] = $langs->transnoentitiesnoconv($column['label']);
		}

		if (!$hasdata) {
			$this->info_box_contents[0][0] = array(
				'td' => 'class="nohover center" colspan="'.$nbcol.'"',
				'text' => '<span class="opacitymedium">'.$langs->trans("BoxNoUnpaidInvoice").'</span>'
			);
			return;
		}

		include_once DOL_DOCUMENT_ROOT.'/core/class/dolgraph.class.php';

		$line = 0;
		$px = new DolGraph();
		if (!$px->isGraphKo()) {
			$labels = array(
				$langs->transnoentitiesnoconv("NotLate"),
				$langs->transnoentitiesnoconv("BoxDaysRange", "1", "30"),
				$langs->transnoentitiesnoconv("BoxDaysRange", "31", "60"),
				$langs->transnoentitiesnoconv("BoxDaysMoreThan", "60")
			);
			$data = array();
			foreach ($labels as $slice => $label) {
				$data[$slice] = array($label);
				foreach ($columns as $key => $column) {
					$data[$slice][] = (float) price2num($amounts[$key][$slice], 'MT');
				}
			}

			$px->SetData($data);
			$px->SetLegend($legend);
			$px->SetMinValue(0);
			$px->SetMaxValue($px->GetCeilMaxValue());
			$px->SetWidth('95%');	// Not 100% to avoid a horizontal scrollbar on the box
			$px->SetHeight('200');
			$px->SetShading(3);
			$px->SetHorizTickIncrement(1);
			$px->SetCssPrefix("cssboxes");
			$px->draw('receivablespayables-'.$user->id.'.png');

			$this->info_box_contents[$line][0] = array(
				'tr' => 'class="oddeven nohover"',
				'td' => 'class="nohover center" colspan="'.$nbcol.'"',
				'textnoformat' => $px->show()
			);
			$line++;
		}

		// Exact amounts below the graph
		$this->info_box_contents[$line][] = array('tr' => 'class="oddeven"', 'td' => 'class="left"', 'text' => '');
		foreach ($columns as $column) {
			$this->info_box_contents[$line][] = array(
				'td' => 'class="right nowraponall"',
				'text' => '<a href="'.dolPrintHTMLForAttributeUrl($column['url']).'">'.$langs->trans($column['label']).'</a>',
				'asis' => 1
			);
		}
		$line++;

		$late = array();
		$credit = array();
		$total = array();
		foreach ($amounts as $key => $amount) {
			$late[$key] = $amount[1] + $amount[2] + $amount[3];
			$credit[$key] = $amount[4];
			$total[$key] = array_sum($amount);
		}
		$this->addAmountLine($line++, $langs->trans("BoxIncludingLate"), $late);
		if ($hascredit) {
			$this->addAmountLine($line++, $langs->trans("BoxCreditsToDeduct"), $credit);
		}
		$this->addAmountLine($line, $langs->trans("Total"), $total, true);
	}

	/**
	 *  Add a line with a label and one amount per column
	 *
	 *  @param	int					$line		Line number
	 *  @param	string				$label		Label
	 *  @param	array<int,float>	$amounts	Amounts
	 *  @param	bool				$istotal	True for the line of total
	 *  @return	void
	 */
	private function addAmountLine($line, $label, $amounts, $istotal = false)
	{
		global $conf, $langs;

		$css = $istotal ? ' liste_total' : '';
		$this->info_box_contents[$line][] = array(
			'tr' => $istotal ? 'class="liste_total"' : 'class="oddeven"',
			'td' => 'class="left'.$css.'"',
			'text' => $label
		);
		foreach ($amounts as $amount) {
			$this->info_box_contents[$line][] = array(
				'td' => 'class="right nowraponall amount'.$css.'"',
				'text' => price(price2num($amount, 'MT'), 0, $langs, 0, -1, -1, $conf->currency)
			);
		}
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
