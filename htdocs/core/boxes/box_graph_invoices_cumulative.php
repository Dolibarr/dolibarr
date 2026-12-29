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
 *	\file       htdocs/core/boxes/box_graph_invoices_cumulative.php
 *	\ingroup    invoices
 *	\brief      Box to show graph of cumulative customer turnover, month after month, compared with previous years
 */
include_once DOL_DOCUMENT_ROOT.'/core/boxes/modules_boxes.php';


/**
 * Class to manage the box to show the cumulative customer turnover graph
 */
class box_graph_invoices_cumulative extends ModeleBoxes
{
	public $boxcode  = "invoicescumulative";
	public $boximg   = "object_bill";
	public $boxlabel = "BoxCumulativeCustomersTurnover";
	public $depends  = array("facture");

	public $widgettype = 'graph';


	/**
	 *  Constructor
	 *
	 * 	@param	DoliDB	$db			Database handler
	 *  @param	string	$param		More parameters
	 */
	public function __construct($db, $param)  // @phpstan-ignore constructor.unusedParameter
	{
		global $user;

		$this->db = $db;

		$this->hidden = !$user->hasRight('facture', 'lire');
	}

	/**
	 *  Convert monthly amounts into cumulative amounts
	 *
	 *  @param	array<int,array<string|int|float>>	$data		Lines array(label, amount of year 1, amount of year 2, ...), one line per month
	 *  @param	int									$nbmonths	Number of months already started in the last year
	 *  @return	array<int,array<string|int|float>>				Same lines with cumulative amounts. Coming months of last year are empty.
	 */
	public static function cumulateData($data, $nbmonths)
	{
		$totals = array();
		$result = array();

		foreach ($data as $month => $line) {
			$lastkey = count($line) - 1;
			$newline = array($line[0]);
			for ($i = 1; $i <= $lastkey; $i++) {
				$totals[$i] = (isset($totals[$i]) ? $totals[$i] : 0) + (float) $line[$i];
				$newline[$i] = ($i == $lastkey && $month >= $nbmonths) ? '' : (float) price2num($totals[$i], 'MT');
			}
			$result[$month] = $newline;
		}

		return $result;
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

		$text = $langs->trans("BoxCumulativeCustomersTurnover");
		$this->info_box_head = array(
			'text' => $text,
			'limit' => dol_strlen($text),
			'graph' => 1
		);

		if (!$user->hasRight('facture', 'lire')) {
			$this->info_box_contents[0][0] = array(
				'td' => 'class="nohover left"',
				'text' => '<span class="opacitymedium">'.$langs->trans("ReadPermissionNotAllowed").'</span>'
			);
			return;
		}

		include_once DOL_DOCUMENT_ROOT.'/core/class/dolgraph.class.php';
		include_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facturestats.class.php';

		$startmonth = getDolGlobalString('GRAPH_USE_FISCAL_YEAR') ? getDolGlobalInt('SOCIETE_FISCAL_MONTH_START', 1) : 1;

		$nowarray = dol_getdate(dol_now(), true);
		$endyear = $nowarray['year'];
		if ($startmonth != 1 && $nowarray['mon'] >= $startmonth) {
			$endyear++;	// A fiscal year is identified by the year of its end
		}
		$startyear = $endyear - getDolGlobalInt('MAIN_NB_OF_YEAR_IN_WIDGET_GRAPH', 3) + 1;	// Default is 3 years
		$nbmonths = (($nowarray['mon'] - $startmonth + 12) % 12) + 1;

		$stats = new FactureStats($this->db, (int) $user->socid, 'customer', 0);
		$stats->where .= " AND f.fk_statut IN (1, 2)";	// Exclude draft and abandoned invoices, they are not part of the turnover

		// No cache here because the cache file is shared with other graphs that use a different filter. The box output has its own cache.
		$data = $stats->getAmountByMonthWithPrevYear($endyear, $startyear, 0, 2, $startmonth);

		$px = new DolGraph();
		$mesg = $px->isGraphKo();
		if ($mesg) {
			$this->info_box_contents[0][0] = array('tr' => 'class="oddeven nohover"', 'td' => 'class="nohover left"', 'maxlength' => 500, 'text' => $mesg);
			return;
		}

		$legend = array();
		for ($i = $startyear; $i <= $endyear; $i++) {
			$legend[] = ($startmonth != 1) ? sprintf("%d/%d", $i - 2001, $i - 2000) : $i;
		}

		$px->SetData(self::cumulateData($data, $nbmonths));
		$px->SetLegend($legend);
		$px->SetMaxValue($px->GetCeilMaxValue());
		$px->SetWidth('95%');	// Not 100% to avoid a horizontal scrollbar on the box
		$px->SetHeight('220');
		$px->SetShading(3);
		$px->SetHorizTickIncrement(1);
		$px->SetCssPrefix("cssboxes");
		$px->draw('invoicescumulative-'.$user->id.'-'.$endyear.'.png');

		$this->info_box_contents[0][0] = array('tr' => 'class="oddeven nohover"', 'td' => 'class="nohover center"', 'textnoformat' => $px->show());
	}

	/**
	 *	Method to show box
	 *
	 *	@param	?array	$head       Array with properties of box title
	 *	@param  ?array	$contents   Array with properties of box lines
	 *  @param	int		$nooutput	No print, only return string
	 *	@return	string
	 */
	public function showBox($head = null, $contents = null, $nooutput = 0)
	{
		return parent::showBox($this->info_box_head, $this->info_box_contents, $nooutput);
	}
}
