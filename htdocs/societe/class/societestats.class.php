<?php
/**
 * \file       htdocs/societe/class/societestats.class.php
 * \ingroup    societe
 * \brief      File for class managing statistics of third parties
 */

include_once DOL_DOCUMENT_ROOT.'/core/class/stats.class.php';

/**
 * Class to manage statistics of third parties
 */
class SocieteStats extends Stats
{
	/**
	 * @var string Name of table without prefix where object is stored
	 */
	public $table_element = 'societe';

	/**
	 * @var User|null User used to apply row level restrictions
	 */
	public $user;

	/**
	 * @var string FROM part of the main SQL request
	 */
	public $from;

	/**
	 * @var string WHERE part of the main SQL request
	 */
	public $where;

	/**
	 * Constructor
	 *
	 * @param DoliDB    $db   Database handler
	 * @param User|null $user User used to apply row level restrictions
	 */
	public function __construct($db, $user = null)
	{
		$this->db = $db;
		$this->user = $user;

		$this->from = MAIN_DB_PREFIX.'societe as s';
		$this->where = 's.entity IN ('.getEntity('societe').')';

		if (is_object($user)) {
			if (!empty($user->socid)) {
				$this->where .= ' AND s.rowid = '.((int) $user->socid);
			}
			if (method_exists($user, 'hasRight')) {
				if (!$user->hasRight('fournisseur', 'lire')) {
					$this->where .= ' AND (s.fournisseur <> 1 OR s.client <> 0)';	// Same rule than the list of third parties
				}
				if (!$user->hasRight('societe', 'client', 'voir')) {
					$this->where .= ' AND EXISTS (SELECT sc.fk_soc FROM '.MAIN_DB_PREFIX.'societe_commerciaux as sc WHERE sc.fk_soc = s.rowid AND sc.fk_user = '.((int) $user->id).')';
				}
			}
		}
	}

	/**
	 * Return statistics for a dimension
	 *
	 * @param string $dimension Dimension: country, region, state, town or month
	 * @param int    $year      Year used only with dimension=month (0 = all years, grouped by year)
	 * @param int    $format    Month label format used only with dimension=month and year>0
	 * @return array<int, mixed> Array of statistics
	 * @throws InvalidArgumentException When the dimension is not allowed
	 */
	public function getByDimension($dimension, $year = 0, $format = 1)
	{
		$dimension = dol_strtolower((string) $dimension);
		if ($dimension === 'month') {
			if ((int) $year > 0) {
				return $this->getNbByMonth((int) $year, (int) $format);
			}
			return $this->getNbByYear();
		}

		$allowed = array('country', 'region', 'state', 'town');
		if (!in_array($dimension, $allowed, true)) {
			throw new InvalidArgumentException('Unknown dimension '.$dimension.'. Allowed values: '.implode(', ', $allowed).', month');
		}

		return $this->getGeoStats($dimension);
	}

	/**
	 * Return the number of third parties created by month for a given year
	 *
	 * @param int $year   Year
	 * @param int $format 0=translated month name, 1=month number, 2=first letter of month
	 * @return array<int<0,11>, array{0:int|string, 1:int}> Array of nb each month
	 */
	public function getNbByMonth($year, $format = 0)
	{
		$sql = "SELECT date_format(s.datec,'%m') as dm, count(*)";
		$sql .= ' FROM '.$this->db->sanitize($this->from, 0, 1, 1);
		$sql .= ' WHERE '.dolSqlDateFilter('s.datec', 0, 0, (int) $year, 1);
		$sql .= ' AND '.$this->where;
		$sql .= ' GROUP BY dm';
		$sql .= $this->db->order('dm', 'DESC');

		return $this->_getNbByMonth((int) $year, $sql, (int) $format);
	}

	/**
	 * Amount statistics are not applicable to third parties.
	 *
	 * @param int $year   Year
	 * @param int $format Month label format
	 * @return array<int<0,11>, array{0:int|string, 1:int|float}> Empty array
	 */
	public function getAmountByMonth($year, $format = 0)
	{
		return array();
	}

	/**
	 * Average statistics are not applicable to third parties.
	 *
	 * @param int $year Year
	 * @return array<int<0,11>, array{0:int|string, 1:int|float}> Empty array
	 */
	public function getAverageByMonth($year)
	{
		return array();
	}

	/**
	 * Return the number of third parties created by year
	 *
	 * @return array<array{0:string, 1:int}> Array of nb each year
	 */
	public function getNbByYear()
	{
		$sql = "SELECT date_format(s.datec,'%Y') as dm, count(*)";
		$sql .= ' FROM '.$this->db->sanitize($this->from, 0, 1, 1);
		$sql .= ' WHERE '.$this->where;
		$sql .= ' GROUP BY dm';
		$sql .= $this->db->order('dm', 'DESC');

		return $this->_getNbByYear($sql);
	}

	/**
	 * Return geographical statistics of third parties
	 *
	 * @param string $dimension Dimension: country, region, state or town
	 * @return array<int, array{code:string, label:string, label2:?string, nb:int, nbactive:int, lastdate:?int}> Array of statistics
	 */
	private function getGeoStats($dimension)
	{
		$sql = 'SELECT COUNT(s.rowid) as nb, SUM(CASE WHEN s.status = 1 THEN 1 ELSE 0 END) as nbactive, MAX(s.datec) as lastdate, co.code, co.label';
		if ($dimension === 'region') {
			$sql .= ', r.nom as label2';
		} elseif ($dimension === 'state') {
			$sql .= ', st.nom as label2';
		} elseif ($dimension === 'town') {
			$sql .= ', s.town as label2';
		}
		$sql .= ' FROM '.MAIN_DB_PREFIX.'societe as s';
		$sql .= ' LEFT JOIN '.MAIN_DB_PREFIX.'c_country as co ON s.fk_pays = co.rowid';
		if ($dimension === 'region' || $dimension === 'state') {
			$sql .= ' LEFT JOIN '.MAIN_DB_PREFIX.'c_departements as st ON s.fk_departement = st.rowid';
		}
		if ($dimension === 'region') {
			$sql .= ' LEFT JOIN '.MAIN_DB_PREFIX.'c_regions as r ON st.fk_region = r.code_region';
		}
		$sql .= ' WHERE '.$this->where;
		$sql .= ' GROUP BY co.code, co.label';
		if ($dimension === 'region') {
			$sql .= ', r.nom';
		} elseif ($dimension === 'state') {
			$sql .= ', st.nom';
		} elseif ($dimension === 'town') {
			$sql .= ', s.town';
		}
		$sql .= $this->db->order('nb', 'DESC');
		$sql .= $this->db->plimit(1000);

		$result = array();
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$result[] = array(
					'code' => (string) $obj->code,
					'label' => (string) $obj->label,
					'label2' => isset($obj->label2) ? (string) $obj->label2 : null,
					'nb' => (int) $obj->nb,
					'nbactive' => (int) $obj->nbactive,
					'lastdate' => !empty($obj->lastdate) ? (int) $this->db->jdate($obj->lastdate) : null
				);
			}
			$this->db->free($resql);
		} else {
			dol_syslog(__METHOD__.' SQL error when retrieving third party statistics: '.$this->db->lasterror(), LOG_ERR);
		}

		return $result;
	}
}
