<?php
/* SPDX-License-Identifier: GPL-3.0-or-later */

require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';

/**
 * Module fixture that refuses an Agenda event created by the collector.
 */
class InterfacePhpunitEmailCollector extends DolibarrTriggers
{
	/**
	 * @param string $action Trigger code
	 * @param CommonObject $object Object being processed
	 * @param User $user Current user
	 * @param Translate $langs Language handler
	 * @param Conf $conf Configuration
	 * @return int Negative on refusal, zero for other events
	 */
	public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
	{
		if ($action === 'ACTION_CREATE') {
			$this->error = 'Test module refused the collected event';
			return -1;
		}
		return 0;
	}
}
