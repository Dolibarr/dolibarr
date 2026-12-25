<?php
/* Copyright (C) 2017       Florian HENRY           <florian.henry@atm-consulting.fr>
 * Copyright (C) 2018-2026  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2024-2026	MDW						<mdeweerd@users.noreply.github.com>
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
 *      \file       htdocs/loan/class/loanschedule.class.php
 *      \ingroup    loan
 *      \brief      File of class to manage schedule of loans
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';


/**
 *		Class to manage Schedule of loans
 */
class LoanSchedule extends CommonObject
{
	/**
	 * @var string ID to identify managed object
	 */
	public $element = 'loan_schedule';

	/**
	 * @var string Name of table without prefix where object is stored
	 */
	public $table_element = 'loan_schedule';

	/**
	 * @var ?int Loan ID
	 */
	public $fk_loan;

	/**
	 * @var int
	 */
	public $bank_account;

	/**
	 * @var int
	 */
	public $bank_line;

	/**
	 * @var int|string Creation date
	 */
	public $datec;

	/**
	 * @var int|string Payment date
	 */
	public $datep;

	/**
	 * @var float[]
	 */
	public $amounts = array(); // Array of amounts
	/**
	 * @var null|float|string  Total amount of payment
	 */
	public $amount_capital;
	/**
	 * @var null|float|string
	 */
	public $amount_insurance;
	/**
	 * @var null|float|string
	 */
	public $amount_interest;

	/**
	 * @var ?int Payment Type ID
	 */
	public $fk_typepayment;

	/**
	 * @var ?string      Payment reference
	 *                  (Cheque or bank transfer reference. Can be "ABC123")
	 */
	public $num_payment;

	/**
	 * @var ?int Bank ID
	 */
	public $fk_bank;

	/**
	 * @var ?int Loan Payment ID
	 */
	public $fk_payment_loan;

	/**
	 * @var ?int Bank ID
	 */
	public $fk_user_creat;

	/**
	 * @var ?int User ID
	 */
	public $fk_user_modif;

	/**
	 * @var LoanSchedule[]
	 * @see LoanSchedule::fetchAll()
	 */
	public $lines = array();

	/**
	 * @deprecated	Use $amount, $amounts
	 * @see $amount, $amounts
	 * @var float
	 */
	public $total;

	/**
	 * @var string
	 */
	public $type_code;
	/**
	 * @var string
	 */
	public $type_label;


	/**
	 *	Constructor
	 *
	 *  @param		DoliDB		$db      Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 *  Create payment of loan into database.
	 *  Use this->amounts to have list of lines for the payment
	 *
	 *  @param      User		$user   	User making payment
	 *  @param      int<0,1>	$notrigger	1=Disable triggers
	 *  @return     int     			Return integer <0 if KO, id of payment if OK
	 */
	public function create($user, $notrigger = 0)
	{
		global $conf, $langs;

		$error = 0;

		$now = dol_now();

		// Validate parameters
		if (!$this->datep) {
			$this->error = 'ErrorBadValueForParameter';
			return -1;
		}

		// Clean parameters
		if (isset($this->fk_loan)) {
			$this->fk_loan = (int) $this->fk_loan;
		}
		if (isset($this->amount_capital)) {
			$this->amount_capital = trim($this->amount_capital ? $this->amount_capital : 0);
		}
		if (isset($this->amount_insurance)) {
			$this->amount_insurance = trim($this->amount_insurance ? $this->amount_insurance : 0);
		}
		if (isset($this->amount_interest)) {
			$this->amount_interest = trim($this->amount_interest ? $this->amount_interest : 0);
		}
		if (isset($this->fk_typepayment)) {
			$this->fk_typepayment = (int) $this->fk_typepayment;
		}
		if (isset($this->fk_bank)) {
			$this->fk_bank = (int) $this->fk_bank;
		}
		if (isset($this->fk_user_creat)) {
			$this->fk_user_creat = (int) $this->fk_user_creat;
		}
		if (isset($this->fk_user_modif)) {
			$this->fk_user_modif = (int) $this->fk_user_modif;
		}

		$totalamount = (float) $this->amount_capital + (float) $this->amount_insurance + (float) $this->amount_interest;
		$totalamount = price2num($totalamount);

		// Check parameters
		if ($totalamount == 0) {
			$this->errors[] = 'Amount must not be "0".';
			return -1; // Negative amounts are accepted for reject prelevement but not null
		}


		$this->db->begin();

		if ($totalamount != 0) {
			$sql = "INSERT INTO ".MAIN_DB_PREFIX.$this->table_element." (fk_loan, datec, datep, amount_capital, amount_insurance, amount_interest,";
			$sql .= " fk_typepayment, fk_user_creat, fk_bank)";
			$sql .= " VALUES (".((int) $this->fk_loan).", '".$this->db->idate($now)."',";
			$sql .= " '".$this->db->idate($this->datep)."',";
			$sql .= " ".price2num($this->amount_capital).",";
			$sql .= " ".price2num($this->amount_insurance).",";
			$sql .= " ".price2num($this->amount_interest).",";
			$sql .= " ".price2num($this->fk_typepayment).", ";
			$sql .= " ".((int) $user->id).",";
			$sql .= " ".((int) $this->fk_bank).")";

			dol_syslog(get_class($this)."::create", LOG_DEBUG);
			$resql = $this->db->query($sql);
			if ($resql) {
				$this->id = $this->db->last_insert_id(MAIN_DB_PREFIX."loan_schedule");
			} else {
				$this->error = $this->db->lasterror();
				$error++;
			}
		}

		if ($totalamount != 0 && !$error && !$notrigger) {
			// Call trigger
			$result = $this->call_trigger('LOANSCHEDULE_CREATE', $user);
			if ($result < 0) {
				$error++;
			}
			// End call triggers
		}

		if ($totalamount != 0 && !$error) {
			$this->db->commit();
			return $this->id;
		} else {
			$this->errors[] = $this->db->lasterror();
			$this->db->rollback();
			return -1;
		}
	}

	/**
	 *  Load object in memory from database
	 *
	 *  @param	int		$id         Id object
	 *  @return int         		Return integer <0 if KO, >0 if OK
	 */
	public function fetch($id)
	{
		global $langs;
		$sql = "SELECT";
		$sql .= " t.rowid,";
		$sql .= " t.fk_loan,";
		$sql .= " t.datec,";
		$sql .= " t.tms,";
		$sql .= " t.datep,";
		$sql .= " t.amount_capital,";
		$sql .= " t.amount_insurance,";
		$sql .= " t.amount_interest,";
		$sql .= " t.fk_typepayment,";
		$sql .= " t.num_payment,";
		$sql .= " t.note_private,";
		$sql .= " t.note_public,";
		$sql .= " t.fk_bank,";
		$sql .= " t.fk_payment_loan,";
		$sql .= " t.fk_user_creat,";
		$sql .= " t.fk_user_modif,";
		$sql .= " pt.code as type_code, pt.libelle as type_label,";
		$sql .= ' b.fk_account';
		$sql .= " FROM ".MAIN_DB_PREFIX.$this->table_element." as t";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."c_paiement as pt ON t.fk_typepayment = pt.id";
		$sql .= ' LEFT JOIN '.MAIN_DB_PREFIX.'bank as b ON t.fk_bank = b.rowid';
		$sql .= " WHERE t.rowid = ".((int) $id);

		dol_syslog(get_class($this)."::fetch", LOG_DEBUG);
		$resql = $this->db->query($sql);
		if ($resql) {
			if ($this->db->num_rows($resql)) {
				$obj = $this->db->fetch_object($resql);

				$this->id = $obj->rowid;
				$this->ref = $obj->rowid;

				$this->fk_loan = $obj->fk_loan;
				$this->datec = $this->db->jdate($obj->datec);
				$this->tms = $this->db->jdate($obj->tms);
				$this->datep = $this->db->jdate($obj->datep);
				$this->amount_capital = $obj->amount_capital;
				$this->amount_insurance = $obj->amount_insurance;
				$this->amount_interest = $obj->amount_interest;
				$this->fk_typepayment = $obj->fk_typepayment;
				$this->num_payment = $obj->num_payment;
				$this->note_private = $obj->note_private;
				$this->note_public = $obj->note_public;
				$this->fk_bank = $obj->fk_bank;
				$this->fk_payment_loan = $obj->fk_payment_loan;
				$this->fk_user_creat = $obj->fk_user_creat;
				$this->fk_user_modif = $obj->fk_user_modif;

				$this->type_code = $obj->type_code;
				$this->type_label = $obj->type_label;

				$this->bank_account = $obj->fk_account;
				$this->bank_line = $obj->fk_bank;
			}
			$this->db->free($resql);

			return 1;
		} else {
			$this->error = "Error ".$this->db->lasterror();
			return -1;
		}
	}


	/**
	 *  Update database
	 *
	 *  @param	User|null	$user        	User that modify
	 *  @param  int			$notrigger	    0=launch triggers after, 1=disable triggers
	 *  @return int         				Return integer <0 if KO, >0 if OK
	 */
	public function update($user = null, $notrigger = 0)
	{
		global $conf, $langs;
		$error = 0;

		// Clean parameters
		if (isset($this->amount_capital)) {
			$this->amount_capital = trim($this->amount_capital);
		}
		if (isset($this->amount_insurance)) {
			$this->amount_insurance = trim($this->amount_insurance);
		}
		if (isset($this->amount_interest)) {
			$this->amount_interest = trim($this->amount_interest);
		}
		if (isset($this->num_payment)) {
			$this->num_payment = trim($this->num_payment);
		}
		if (isset($this->note_private)) {
			$this->note_private = trim($this->note_private);
		}
		if (isset($this->note_public)) {
			$this->note_public = trim($this->note_public);
		}
		if (isset($this->fk_bank)) {
			$this->fk_bank = (int) $this->fk_bank;
		}
		if (isset($this->fk_payment_loan)) {
			$this->fk_payment_loan = (int) $this->fk_payment_loan;
		}

		// Check parameters
		// Put here code to add control on parameters values

		// Update request
		$sql = "UPDATE ".MAIN_DB_PREFIX.$this->table_element." SET";

		$sql .= " fk_loan=".(isset($this->fk_loan) ? ((int) $this->fk_loan) : "null").",";
		$sql .= " datec=".(dol_strlen($this->datec) != 0 ? "'".$this->db->idate($this->datec)."'" : 'null').",";
		$sql .= " tms=".(dol_strlen((string) $this->tms) != 0 ? "'".$this->db->idate($this->tms)."'" : 'null').",";
		$sql .= " datep=".(dol_strlen($this->datep) != 0 ? "'".$this->db->idate($this->datep)."'" : 'null').",";
		$sql .= " amount_capital=".(isset($this->amount_capital) ? ((float) $this->amount_capital) : "null").",";
		$sql .= " amount_insurance=".(isset($this->amount_insurance) ? ((float) $this->amount_insurance) : "null").",";
		$sql .= " amount_interest=".(isset($this->amount_interest) ? ((float) $this->amount_interest) : "null").",";
		$sql .= " fk_typepayment=".(isset($this->fk_typepayment) ? ((int) $this->fk_typepayment) : "null").",";
		$sql .= " num_payment=".(isset($this->num_payment) ? "'".$this->db->escape($this->num_payment)."'" : "null").",";
		$sql .= " note_private=".(isset($this->note_private) ? "'".$this->db->escape($this->note_private)."'" : "null").",";
		$sql .= " note_public=".(isset($this->note_public) ? "'".$this->db->escape($this->note_public)."'" : "null").",";
		$sql .= " fk_bank=".(isset($this->fk_bank) ? ((int) $this->fk_bank) : "null").",";
		$sql .= " fk_payment_loan=".(isset($this->fk_payment_loan) ? ((int) $this->fk_payment_loan) : "null").",";
		$sql .= " fk_user_creat=".(isset($this->fk_user_creat) ? ((int) $this->fk_user_creat) : "null").",";
		$sql .= " fk_user_modif=".(isset($this->fk_user_modif) ? ((int) $this->fk_user_modif) : "null");

		$sql .= " WHERE rowid=".((int) $this->id);

		$this->db->begin();

		dol_syslog(get_class($this)."::update", LOG_DEBUG);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$error++;
			$this->errors[] = "Error ".$this->db->lasterror();
		}

		if (!$error && $user && !$notrigger) {
			// Call trigger
			$result = $this->call_trigger('LOANSCHEDULE_MODIFY', $user);
			if ($result < 0) {
				$error++;
			}
			// End call triggers
		}

		// Commit or rollback
		if ($error) {
			$this->db->rollback();
			return -1 * $error;
		} else {
			$this->db->commit();
			return 1;
		}
	}


	/**
	 *  Delete object in database
	 *
	 *  @param	User	$user        	User that delete
	 *  @param  int		$notrigger		0=launch triggers after, 1=disable triggers
	 *  @return int						Return integer <0 if KO, >0 if OK
	 */
	public function delete($user, $notrigger = 0)
	{
		global $conf, $langs;
		$error = 0;

		$this->db->begin();

		if (!$error) {
			$sql = "DELETE FROM ".MAIN_DB_PREFIX.$this->table_element;
			$sql .= " WHERE rowid=".((int) $this->id);

			dol_syslog(get_class($this)."::delete", LOG_DEBUG);
			$resql = $this->db->query($sql);
			if (!$resql) {
				$error++;
				$this->errors[] = "Error ".$this->db->lasterror();
			}
		}

		if (!$error && !$notrigger) {
			// Call trigger
			$result = $this->call_trigger('LOANSCHEDULE_DELETE', $user);
			if ($result < 0) {
				$error++;
			}
			// End call triggers
		}

		// Commit or rollback
		if ($error) {
			foreach ($this->errors as $errmsg) {
				dol_syslog(get_class($this)."::delete ".$errmsg, LOG_ERR);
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
	 * Calculate Monthly Payments
	 *
	 * @param   double  $capital        Capital
	 * @param   double  $rate           rate
	 * @param   int     $nbterm         nb term
	 * @param   int     $frequency      Number of payments per year (52, 26, 12, 4, 2 or 1)
	 * @param   int     $interest_basis 0 = rate / number of payments per year, 1 = daily (rate x days / 365, average period)
	 * @param   float   $balloon        Balloon / residual paid with the last payment, on top of the last instalment (0 = none)
	 * @return  double                  mensuality
	 */
	public function calcMonthlyPayments($capital, $rate, $nbterm, $frequency = 12, $interest_basis = 0, $balloon = 0)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/loan.lib.php';

		$result = '';

		if (!empty($capital) && !empty($nbterm)) {
			if (!empty($rate)) {
				$periodrate = loanPeriodRate($rate, $frequency, $interest_basis);
				// With a balloon, only what is not left for the balloon (its present value) is repaid by the instalments
				$result = (($capital - (float) $balloon / pow(1 + $periodrate, $nbterm)) * $periodrate) / (1 - pow((1 + $periodrate), ($nbterm * -1)));
			} else {
				$result = ($capital - (float) $balloon) / $nbterm;
			}
		}

		return $result;
	}


	/**
	 *  Load all object in memory from database
	 *
	 *  @param	int		$loanid     Id object
	 *  @return int         		Return integer <0 if KO, >0 if OK
	 */
	public function fetchAll($loanid)
	{
		$sql = "SELECT";
		$sql .= " t.rowid,";
		$sql .= " t.fk_loan,";
		$sql .= " t.datec,";
		$sql .= " t.tms,";
		$sql .= " t.datep,";
		$sql .= " t.amount_capital,";
		$sql .= " t.amount_insurance,";
		$sql .= " t.amount_interest,";
		$sql .= " t.fk_typepayment,";
		$sql .= " t.num_payment,";
		$sql .= " t.note_private,";
		$sql .= " t.note_public,";
		$sql .= " t.fk_bank,";
		$sql .= " t.fk_payment_loan,";
		$sql .= " t.fk_user_creat,";
		$sql .= " t.fk_user_modif";
		$sql .= " FROM ".MAIN_DB_PREFIX.$this->table_element." as t";
		$sql .= " WHERE t.fk_loan = ".((int) $loanid);

		dol_syslog(get_class($this)."::fetchAll", LOG_DEBUG);
		$resql = $this->db->query($sql);

		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$line = new LoanSchedule($this->db);
				$line->id = $obj->rowid;
				$line->ref = $obj->rowid;

				$line->fk_loan = $obj->fk_loan;
				$line->datec = $this->db->jdate($obj->datec);
				$line->tms = $this->db->jdate($obj->tms);
				$line->datep = $this->db->jdate($obj->datep);
				$line->amount_capital = $obj->amount_capital;
				$line->amount_insurance = $obj->amount_insurance;
				$line->amount_interest = $obj->amount_interest;
				$line->fk_typepayment = $obj->fk_typepayment;
				$line->num_payment = $obj->num_payment;
				$line->note_private = $obj->note_private;
				$line->note_public = $obj->note_public;
				$line->fk_bank = $obj->fk_bank;
				$line->fk_payment_loan = $obj->fk_payment_loan;
				$line->fk_user_creat = $obj->fk_user_creat;
				$line->fk_user_modif = $obj->fk_user_modif;

				$this->lines[] = $line;
			}
			$this->db->free($resql);
			return 1;
		} else {
			$this->error = "Error ".$this->db->lasterror();
			return -1;
		}
	}

	/**
	 *  transPayment
	 *
	 *  @return void
	 */
	private function transPayment() // @phpstan-ignore-line
	{
		require_once DOL_DOCUMENT_ROOT.'/loan/class/loan.class.php';
		require_once DOL_DOCUMENT_ROOT.'/core/lib/loan.lib.php';
		require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';

		$toinsert = array();

		$sql = "SELECT l.rowid";
		$sql .= " FROM ".MAIN_DB_PREFIX."loan as l";
		$sql .= " WHERE l.paid = 0";
		$resql = $this->db->query($sql);

		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$lastrecorded = $this->lastPayment($obj->rowid);
				$toinsert = $this->paimenttorecord($obj->rowid, $lastrecorded);
				if (count($toinsert) > 0) {
					foreach ($toinsert as $echid) {
						$this->db->begin();
						$sql = "INSERT INTO ".MAIN_DB_PREFIX."payment_loan ";
						$sql .= "(fk_loan,datec,tms,datep,amount_capital,amount_insurance,amount_interest,fk_typepayment,num_payment,note_private,note_public,fk_bank,fk_user_creat,fk_user_modif) ";
						$sql .= "SELECT fk_loan,datec,tms,datep,amount_capital,amount_insurance,amount_interest,fk_typepayment,num_payment,note_private,note_public,fk_bank,fk_user_creat,fk_user_modif";
						$sql .= " FROM ".MAIN_DB_PREFIX."loan_schedule WHERE rowid =".((int) $echid);
						$res = $this->db->query($sql);
						if ($res) {
							$this->db->commit();
						} else {
							$this->db->rollback();
						}
					}
				}
			}
		}
	}


	/**
	 *  lastpayment
	 *
	 *  @param  int    $loanid     Loan id
	 *  @return int                Return integer < 0 if KO, Date > 0 if OK
	 */
	private function lastPayment($loanid)
	{
		$sql = "SELECT p.datep";
		$sql .= " FROM ".MAIN_DB_PREFIX."payment_loan as p ";
		$sql .= " WHERE p.fk_loan = ".((int) $loanid);
		$sql .= " ORDER BY p.datep DESC ";
		$sql .= " LIMIT 1 ";

		$resql = $this->db->query($sql);

		if ($resql) {
			$obj = $this->db->fetch_object($resql);
			return $this->db->jdate($obj->datep);
		} else {
			return -1;
		}
	}

	/**
	 *  paimenttorecord
	 *
	 *  @param  int		$loanid		Loan id
	 *  @param  int		$datemax	Date max
	 *  @return int[]				Array of id
	 */
	public function paimenttorecord($loanid, $datemax)
	{
		$result = array();

		$sql = "SELECT p.rowid";
		$sql .= " FROM ".MAIN_DB_PREFIX.$this->table_element." as p ";
		$sql .= " WHERE p.fk_loan = ".((int) $loanid);
		if (!empty($datemax)) {
			$sql .= " AND p.datep > '".$this->db->idate($datemax)."'";
		}
		$sql .= " AND p.datep <= '".$this->db->idate(dol_now())."'";

		$resql = $this->db->query($sql);

		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$result[] = $obj->rowid;
			}
		}

		return $result;
	}

	/**
	 *  Create the payments of the terms that are due, for all loans that have a schedule and are not fully paid.
	 *  A loan is classified as paid once its last term is paid.
	 *  CAN BE A CRON TASK
	 *
	 *  @param	int		$nbdaysmax	Ignore terms that were due more than this number of days ago (0=No limit)
	 *  @return	int					0 if OK, <>0 if KO (this function is used also by cron so only 0 is OK)
	 */
	public function createPaymentsOfDueTerms($nbdaysmax = 30)
	{
		global $conf, $langs, $user;

		$langs->load("loan");

		$this->output = '';
		$this->error = '';
		$this->errors = array();

		if (!isModEnabled('loan')) { // Should not happen. If module disabled, cron job should not be visible.
			$this->output = $langs->trans('ModuleNotEnabled', $langs->transnoentitiesnoconv("Loan"));
			return 0;
		}

		require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
		require_once DOL_DOCUMENT_ROOT.'/loan/class/loan.class.php';
		require_once DOL_DOCUMENT_ROOT.'/loan/class/paymentloan.class.php';

		$nbdaysmax = (int) $nbdaysmax;
		$tmp = dol_getdate(dol_now());
		$startofday = dol_mktime(0, 0, 0, $tmp['mon'], $tmp['mday'], $tmp['year'], 'tzserver');
		$endofday = dol_mktime(23, 59, 59, $tmp['mon'], $tmp['mday'], $tmp['year'], 'tzserver');

		// The link to the payment is kept on the term when a payment is deleted, so a payment deleted by a user is not created again
		$sql = "SELECT ls.rowid, ls.fk_loan, l.label, l.fk_bank";
		$sql .= " FROM ".MAIN_DB_PREFIX."loan_schedule as ls";
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."loan as l ON l.rowid = ls.fk_loan";
		$sql .= " WHERE l.entity = ".((int) $conf->entity); // Do not use getEntity('loan') here, we want the batch to be on its entity only
		$sql .= " AND l.paid <> ".((int) Loan::STATUS_PAID);
		$sql .= " AND (ls.fk_bank IS NULL OR ls.fk_bank = 0)";
		$sql .= " AND (ls.fk_payment_loan IS NULL OR ls.fk_payment_loan = 0)";
		$sql .= " AND ls.datep <= '".$this->db->idate($endofday)."'";
		if ($nbdaysmax > 0) {
			$sql .= " AND ls.datep >= '".$this->db->idate(dol_time_plus_duree($startofday, -$nbdaysmax, 'd'))."'";
		}
		$sql .= " ORDER BY ls.fk_loan, ls.datep, ls.rowid";

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return 1;
		}

		$nbok = 0;
		while ($obj = $this->db->fetch_object($resql)) {
			$term = new LoanSchedule($this->db);
			if ($term->fetch($obj->rowid) <= 0) {
				$this->errors[] = $obj->label.': '.$term->error;
				continue;
			}
			if ($term->createPayment($user, (int) $obj->fk_bank, (string) $obj->label) > 0) {
				$nbok++;
			} else {
				$this->errors[] = $obj->label.' ('.dol_print_date($term->datep, 'day').'): '.$term->error;
			}
		}
		$this->db->free($resql);

		$this->output = $langs->trans('LoanNbPaymentsCreated', $nbok);
		if (count($this->errors) > 0) {
			$this->error = implode(', ', $this->errors);
			dol_syslog(__METHOD__.' '.$this->error, LOG_ERR);
			return 1;
		}

		return 0;
	}

	/**
	 *  Create the payment of this term, on its due date and with its amounts, and classify the loan as paid if no term remains unpaid
	 *
	 *  @param	User	$user			User that creates the payment
	 *  @param	int		$accountid		Id of the bank account to debit
	 *  @param	string	$label			Label of the loan
	 *  @return	int						Id of the payment if OK, <0 if KO
	 */
	private function createPayment($user, $accountid, $label)
	{
		global $langs;

		require_once DOL_DOCUMENT_ROOT.'/loan/class/loan.class.php';
		require_once DOL_DOCUMENT_ROOT.'/loan/class/paymentloan.class.php';

		if (isModEnabled("bank") && $accountid <= 0) {
			$this->error = $langs->transnoentitiesnoconv("ErrorFieldRequired", $langs->transnoentitiesnoconv("BankAccount"));
			return -1;
		}

		$this->db->begin();

		$payment = new PaymentLoan($this->db);
		$payment->chid = $this->fk_loan;
		$payment->datep = $this->datep;
		$payment->label = $label;
		$payment->amount_capital = $this->amount_capital;
		$payment->amount_insurance = $this->amount_insurance;
		$payment->amount_interest = $this->amount_interest;
		$payment->paymenttype = $this->fk_typepayment;

		$result = $payment->create($user);
		if ($result > 0) {
			// @phan-suppress-next-line PhanPluginSuspiciousParamOrder
			$result = $payment->addPaymentToBank($user, $this->fk_loan, 'payment_loan', '(LoanPayment)', $accountid, '', '');
		}
		if ($result <= 0) {
			$this->error = ($payment->error ? $payment->error : $langs->transnoentitiesnoconv('ErrorNoPaymentDefined'));
			$this->db->rollback();
			return -1;
		}

		$this->fk_bank = $payment->fk_bank;
		$this->fk_payment_loan = $payment->id;
		if ($this->update($user) <= 0) {
			$this->error = $this->errorsToString();
			$this->db->rollback();
			return -1;
		}

		// A term is unpaid when it has no bank line, or no payment if the module bank is disabled
		$sql = "SELECT COUNT(rowid) as nb FROM ".MAIN_DB_PREFIX."loan_schedule";
		$sql .= " WHERE fk_loan = ".((int) $this->fk_loan);
		$sql .= " AND (".(isModEnabled("bank") ? "fk_bank IS NULL OR fk_bank = 0" : "fk_payment_loan IS NULL OR fk_payment_loan = 0").")";
		$resql = $this->db->query($sql);
		$obj = ($resql ? $this->db->fetch_object($resql) : null);
		if (!$obj) {
			$this->error = $this->db->lasterror();
			$this->db->rollback();
			return -1;
		}
		if ((int) $obj->nb == 0) {
			$loan = new Loan($this->db);
			if ($loan->fetch($this->fk_loan) <= 0 || $loan->setPaid($user) <= 0) {
				$this->error = $loan->error;
				$this->db->rollback();
				return -1;
			}
		}

		$this->db->commit();
		return $payment->id;
	}
}
