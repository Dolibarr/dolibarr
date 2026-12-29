<?php
/* Module descriptor for ticket system
 * Copyright (C) 2013-2016  Jean-François FERRY     <hello@librethic.io>
 * Copyright (C) 2016       Christophe Battarel     <christophe@altairis.fr>
 * Copyright (C) 2019-2026  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2024-2026	MDW						<mdeweerd@users.noreply.github.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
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
 *     \file        htdocs/core/boxes/box_graph_nb_ticket_last_x_days.php
 *     \ingroup     ticket
 *     \brief       This box shows the number of new daily tickets the last X days
 */
require_once DOL_DOCUMENT_ROOT."/core/boxes/modules_boxes.php";

/**
 * Class to manage the box to show new daily tickets
 */
class box_graph_nb_ticket_last_x_days extends ModeleBoxes
{
	public $boxcode = "box_graph_nb_ticket_last_x_days";
	public $boximg  = "ticket";
	/**
	 * @var string
	 */
	public $boxlabel;
	public $depends = array("ticket");

	public $widgettype = 'graph';

	/**
	 * Constructor
	 *  @param  DoliDB  $db         Database handler
	 *  @param  string  $param      More parameters
	 */
	public function __construct($db, $param = '')  // @phpstan-ignore constructor.unusedParameter
	{
		global $langs;
		$langs->load("boxes");
		$this->db = $db;

		$this->boxlabel = $langs->transnoentitiesnoconv("BoxNumberOfTicketByDay");
	}

	/**
	 * Load data into info_box_contents array to show array later.
	 *
	 *     @param  int $max Maximum number of records to load
	 *     @return void
	 */
	public function loadBox($max = 5)
	{
		global $conf, $user, $langs;
		$dataseries = array();
		$graphtoshow = "";

		$badgeStatus0 = '#cbd3d3'; // draft
		$badgeStatus1 = '#bc9526'; // validated
		$badgeStatus1b = '#bc9526'; // validated
		$badgeStatus2 = '#9c9c26'; // approved
		$badgeStatus3 = '#bca52b';
		$badgeStatus4 = '#25a580'; // Color ok
		$badgeStatus4b = '#25a580'; // Color ok
		$badgeStatus5 = '#cad2d2';
		$badgeStatus6 = '#cad2d2';
		$badgeStatus7 = '#baa32b';
		$badgeStatus8 = '#993013';
		$badgeStatus9 = '#e7f0f0';
		$theme_vars_file = dol_getThemeFilePath('theme_vars.inc.php');
		if ($theme_vars_file) {
			include $theme_vars_file;
		}
		$this->max = $max;


		// Field name must be <cookiename>_<key> so DOL_AUTOSET_COOKIE in main.inc.php can save it into cookie DOLUSER_ticket_last_days
		$param_day = 'DOLUSER_ticket_last_days_days';
		$autosetarray = preg_split("/[,;:]+/", GETPOST('DOL_AUTOSET_COOKIE'));
		if (in_array('DOLUSER_ticket_last_days', $autosetarray)) {
			$days = GETPOSTINT($param_day);
		} else {
			$tmparray = (!empty($_COOKIE['DOLUSER_ticket_last_days']) ? json_decode($_COOKIE['DOLUSER_ticket_last_days'], true) : array());
			$days = ((is_array($tmparray) && !empty($tmparray['days'])) ? (int) $tmparray['days'] : 0);
		}
		if ($days <= 0) {
			$days = 7;
		} elseif ($days >= 15) {
			$days = 14;
		}
		require_once DOL_DOCUMENT_ROOT."/ticket/class/ticket.class.php";
		$text = $langs->trans("BoxTicketLastXDays", $days).'&nbsp;'.img_picto('', 'filter.png', 'id="idsubimgDOLUSER_ticket_last_days" class="linkobject"');
		$this->info_box_head = array(
			'text' => $text,
			'limit' => dol_strlen($text)
		);
		$today = dol_now();
		$intervaltoadd = 1;
		$minimumdatec = dol_time_plus_duree($today, -1 * ($days - 1), 'd');
		$minimumdatecformated = dol_print_date($minimumdatec, 'dayrfc');

		if ($user->hasRight('ticket', 'read')) {
			$sql = "SELECT CAST(t.datec AS DATE) as datec, COUNT(t.datec) as nb";
			$sql .= " FROM ".MAIN_DB_PREFIX."ticket as t";
			$sql .= " WHERE t.entity IN (".getEntity('ticket').")";
			// External users: only tickets of their third party
			if (!empty($user->socid)) {
				$sql .= " AND t.fk_soc = ".((int) $user->socid);
			}

			$sql .= " AND CAST(t.datec AS DATE) > '".$this->db->idate($minimumdatec)."'";
			$sql .= " GROUP BY CAST(t.datec AS DATE)";

			$resql = $this->db->query($sql);
			if ($resql) {
				$num = $this->db->num_rows($resql);
				$i = 0;
				while ($i < $num) {
					$objp = $this->db->fetch_object($resql);
					while ($minimumdatecformated < $objp->datec) {
						$dataseries[] = array('label' => dol_print_date($minimumdatec, 'day'), 'data' => 0);
						$minimumdatec = dol_time_plus_duree($minimumdatec, $intervaltoadd, 'd');
						$minimumdatecformated = dol_print_date($minimumdatec, 'dayrfc');
					}
					$dataseries[] = array('label' => dol_print_date($this->db->jdate($objp->datec), 'day'), 'data' => $objp->nb);
					$minimumdatec = dol_time_plus_duree($minimumdatec, $intervaltoadd, 'd');
					$minimumdatecformated = dol_print_date($minimumdatec, 'dayrfc');
					$i++;
				}
				while (count($dataseries) < $days) {
					$dataseries[] = array('label' => dol_print_date($minimumdatec, 'day'), 'data' => 0);
					$minimumdatec = dol_time_plus_duree($minimumdatec, $intervaltoadd, 'd');
					$minimumdatecformated = dol_print_date($minimumdatec, 'dayrfc');
					$i++;
				}
			} else {
				dol_print_error($this->db);
			}
			$stringtoshow = '<div class="div-table-responsive-no-min">';
			$stringtoshow .= '<script nonce="'.getNonce().'" type="text/javascript">
				jQuery(document).ready(function() {
					jQuery("#idsubimgDOLUSER_ticket_last_days").click(function() {
						jQuery("#idfilterDOLUSER_ticket_last_days").toggle();
					});
				});
				</script>';
			$stringtoshow .= '<div class="center hideobject" id="idfilterDOLUSER_ticket_last_days">'; // hideobject is to start hidden
			$stringtoshow .= '<form class="flat formboxfilter" method="POST" action="'.dolBuildUrl($_SERVER["PHP_SELF"]).'">';
			$stringtoshow .= '<input type="hidden" name="token" value="'.newToken().'">';
			$stringtoshow .= '<input type="hidden" name="action" value="refresh">';
			$stringtoshow .= '<input type="hidden" name="DOL_AUTOSET_COOKIE" value="DOLUSER_ticket_last_days:days">';
			$stringtoshow .= ' <input class="flat" size="4" type="text" name="'.$param_day.'" value="'.$days.'">'.$langs->trans("Days");
			$stringtoshow .= '<input type="image" alt="'.$langs->trans("Refresh").'" src="'.img_picto($langs->trans("Refresh"), 'refresh.png', '', 0, 1).'">';
			$stringtoshow .= '</form>';
			$stringtoshow .= '</div>';

			include_once DOL_DOCUMENT_ROOT.'/core/class/dolgraph.class.php';
			$px1 = new DolGraph();

			$mesg = $px1->isGraphKo();
			$totalnb = 0;
			if (!$mesg) {
				$data = array();
				foreach ($dataseries as $value) {
					$data[] = array($value['label'], $value['data']);
					$totalnb += $value['data'];
				}
				$px1->SetData($data);
				//$px1->setShowLegend(2);
				$px1->setShowLegend(0);
				$px1->SetType(array('bars'));
				$px1->SetLegend(array($langs->trans('BoxNumberOfTicketByDay')));
				$px1->SetMaxValue($px1->GetCeilMaxValue());
				$px1->SetHeight(192);
				$px1->SetShading(3);
				$px1->SetHorizTickIncrement(1);
				$px1->SetCssPrefix("cssboxes");
				$px1->mode = 'depth';

				$px1->draw('idgraphticketlastxdays');
				$graphtoshow = $px1->show($totalnb ? 0 : 1);
			}
			if ($totalnb) {
				$stringtoshow .= $graphtoshow;
			}
			$stringtoshow .= '</div>';
			if ($totalnb) {
				$this->info_box_contents[][] = array(
					'td' => 'center',
					'text' => $stringtoshow
				);
			} else {
				$this->info_box_contents[0][0] = array(
					'td' => 'class="center"',
					'text' => '<span class="opacitymedium">'.$stringtoshow.$langs->trans("BoxNoTicketLastXDays", $days).'</span>'
				);
			}
		} else {
			$this->info_box_contents[0][0] = array(
				'td' => 'class="left"',
				'text' => '<span class="opacitymedium">'.$langs->trans("ReadPermissionNotAllowed").'</span>'
			);
		}
	}



	/**
	 *	Method to show box.  Called when the box needs to be displayed.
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
