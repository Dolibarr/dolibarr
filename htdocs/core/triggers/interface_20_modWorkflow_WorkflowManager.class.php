<?php
/* Copyright (C) 2010      Regis Houssin       <regis.houssin@inodbox.com>
 * Copyright (C) 2011-2017 Laurent Destailleur <eldy@users.sourceforge.net>
 * Copyright (C) 2014      Marcos García       <marcosgdf@gmail.com>
 * Copyright (C) 2022-2024 Ferran Marcet       <fmarcet@2byte.es>
 * Copyright (C) 2023      Alexandre Janniaux  <alexandre.janniaux@gmail.com>
 * Copyright (C) 2024-2025	MDW					<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2025       Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2026      Lenin Rivas      	<lenin.rivas777@gmail.com>
 * Copyright (C) 2026		Jose Martinez			<jose.martinez@pichinov.com>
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
 *  \file       htdocs/core/triggers/interface_20_modWorkflow_WorkflowManager.class.php
 *  \ingroup    core
 *  \brief      Trigger file for workflows
 */

require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';


/**
 *  Class of triggers for workflow module
 */

class InterfaceWorkflowManager extends DolibarrTriggers
{
	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;

		$this->name = preg_replace('/^Interface/i', '', get_class($this));
		$this->family = "core";
		$this->description = "Triggers of this module allows to manage workflows";
		$this->version = self::VERSIONS['prod'];
		$this->picto = 'technic';
		$this->errors = [];
	}

	/**
	 * Function called when a Dolibarr business event is done.
	 * All functions "runTrigger" are triggered if file is inside directory htdocs/core/triggers or htdocs/module/code/triggers (and declared)
	 *
	 * @param string		$action		Event action code
	 * @param CommonObject	$object     Object
	 * @param User		    $user       Object user
	 * @param Translate 	$langs      Object langs
	 * @param Conf		    $conf       Object conf
	 * @return int         				Return integer <0 if KO, 0 if no triggered ran, >0 if OK
	 */
	public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
	{
		if (empty($conf->workflow) || empty($conf->workflow->enabled)) {
			return 0; // Module not active, we do nothing
		}

		$ret = 0;

		// Proposals to order
		if ($action == 'PROPAL_CLOSE_SIGNED' && $object instanceof Propal) {
			dol_syslog("Trigger '".$this->name."' for action '$action' launched by ".__FILE__.". id=".$object->id);
			// If workflow to create order is on.
			if (isModEnabled('order') && getDolGlobalString('WORKFLOW_PROPAL_AUTOCREATE_ORDER')) {
				if (!empty($object->context['closedfromonlinesignature'])) {
					// If signature was done from the online signature page,
					// we must force permission to create order so the workflow action will work.
					// The technical user of that page has no rights loaded, so initialise the object first.
					if (empty($user->rights->commande)) {
						$user->rights->commande = new stdClass();
					}
					$user->rights->commande->creer = 1;
				}
				$object->fetchObjectLinked();
				if (!empty($object->linkedObjectsIds['commande'])) {
					if (empty($object->context['closedfromonlinesignature'])) {
						$langs->load("orders");
						setEventMessages($langs->trans("OrderExists"), null, 'warnings');
					}
					return $ret;
				}

				include_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
				$newobject = new Commande($this->db);

				$newobject->context['createfrompropal'] = 'createfrompropal';
				$newobject->context['origin'] = $object->element;
				$newobject->context['origin_id'] = $object->id;

				$ret = $newobject->createFromProposal($object, $user);
				if ($ret < 0) {
					$this->setErrorsFromObject($newobject);
				}

				$object->clearObjectLinkedCache();

				return (int) $ret;
			}
		}

		// Order to invoice
		if ($action == 'ORDER_CLOSE' && $object instanceof Commande) {
			dol_syslog("Trigger '".$this->name."' for action '$action' launched by ".__FILE__.". id=".$object->id);
			if (isModEnabled('invoice') && getDolGlobalString('WORKFLOW_ORDER_AUTOCREATE_INVOICE')) {
				include_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
				'@phan-var-force Commande $object';
				$newobject = new Facture($this->db);

				$newobject->context['createfromorder'] = 'createfromorder';
				$newobject->context['origin'] = $object->element;
				$newobject->context['origin_id'] = $object->id;

				$ret = $newobject->createFromOrder($object, $user);
				if ($ret < 0) {
					$this->setErrorsFromObject($newobject);
				} else {
					if (empty($object->fk_account) && !empty($object->thirdparty->fk_account) && !getDolGlobalInt('BANK_ASK_PAYMENT_BANK_DURING_ORDER')) {
						$ret = $newobject->setBankAccount((int) $object->thirdparty->fk_account, 1, $user);
						if ($ret < 0) {
							$this->setErrorsFromObject($newobject);
						}
					}
				}

				$object->clearObjectLinkedCache();

				return $ret;
			}
		}

		// Order classify billed proposal
		if ($action == 'ORDER_CLASSIFY_BILLED' && $object instanceof Commande) {
			dol_syslog("Trigger '".$this->name."' for action '$action' launched by ".__FILE__.". id=".$object->id);
			if (isModEnabled("propal") && !empty($conf->workflow->enabled) && getDolGlobalString('WORKFLOW_ORDER_CLASSIFY_BILLED_PROPAL')) {
				$object->fetchObjectLinked(0, 'propal', $object->id, $object->element);
				if (!empty($object->linkedObjects['propal'])) {
					$totalonlinkedelements = 0;
					foreach ($object->linkedObjects['propal'] as $element) {
						/** @var Propal $element */
						if ($element->status == Propal::STATUS_SIGNED || $element->status == Propal::STATUS_BILLED) {
							$totalonlinkedelements += $element->total_ht;
						}
					}
					dol_syslog("Amount of linked proposals = ".$totalonlinkedelements.", of order = ".$object->total_ht.", egality is ".json_encode($totalonlinkedelements == $object->total_ht));
					if ($this->shouldClassify($conf, $totalonlinkedelements, (float) $object->total_ht)) {
						foreach ($object->linkedObjects['propal'] as $element) {
							/** @var Propal $element */
							$ret = $element->classifyBilled($user);
							if ($ret < 0) {
								$this->setErrorsFromObject($element);
							}
						}
					}
				}
				return $ret;
			}
		}

		// classify billed order & billed propososal
		if ($action == 'BILL_VALIDATE' && $object instanceof Facture) {
			dol_syslog("Trigger '".$this->name."' for action '$action' launched by ".__FILE__.". id=".$object->id);

			// First classify billed the order to allow the proposal classify process
			if (isModEnabled('order') && !empty($conf->workflow->enabled) && getDolGlobalString('WORKFLOW_INVOICE_AMOUNT_CLASSIFY_BILLED_ORDER')) {
				$object->fetchObjectLinked(0, 'commande', $object->id, $object->element);
				if (!empty($object->linkedObjects['commande'])) {
					$totalonlinkedelements = 0;
					$use_multicurrency = (!empty($object->multicurrency_code) && $object->multicurrency_code != $conf->currency);
					foreach ($object->linkedObjects['commande'] as $element) {
						/** @var Commande $element */
						if ($element->status == Commande::STATUS_VALIDATED || $element->status == Commande::STATUS_SHIPMENTONPROCESS || $element->status == Commande::STATUS_CLOSED) {
							if ($use_multicurrency && !empty($element->multicurrency_code) && $element->multicurrency_code == $object->multicurrency_code) {
								$totalonlinkedelements += $element->multicurrency_total_ht;
							} else {
								$totalonlinkedelements += $element->total_ht;
							}
						}
					}
					$object_total = ($use_multicurrency ? $object->multicurrency_total_ht : $object->total_ht);
					dol_syslog("Amount of linked orders = ".$totalonlinkedelements.", of invoice = ".$object_total.", egality is ".json_encode($totalonlinkedelements == $object_total));
					if ($this->shouldClassify($conf, $totalonlinkedelements, (float) $object_total)) {
						foreach ($object->linkedObjects['commande'] as $element) {
							/** @var Commande $element */
							$ret = $element->classifyBilled($user);
							if ($ret < 0) {
								$this->setErrorsFromObject($element);
							}
						}
					}
				}
			}

			// Second classify billed the proposal.
			if (isModEnabled("propal") && !empty($conf->workflow->enabled) && getDolGlobalString('WORKFLOW_INVOICE_CLASSIFY_BILLED_PROPAL')) {
				$object->fetchObjectLinked(0, 'propal', $object->id, $object->element);
				if (!empty($object->linkedObjects['propal'])) {
					$totalonlinkedelements = 0;
					$use_multicurrency = (!empty($object->multicurrency_code) && $object->multicurrency_code != $conf->currency);
					foreach ($object->linkedObjects['propal'] as $element) {
						/** @var Propal $element */
						if ($element->status == Propal::STATUS_SIGNED || $element->status == Propal::STATUS_BILLED) {
							if ($use_multicurrency && !empty($element->multicurrency_code) && $element->multicurrency_code == $object->multicurrency_code) {
								$totalonlinkedelements += $element->multicurrency_total_ht;
							} else {
								$totalonlinkedelements += $element->total_ht;
							}
						}
					}
					$object_total = ($use_multicurrency ? $object->multicurrency_total_ht : $object->total_ht);
					dol_syslog("Amount of linked proposals = ".$totalonlinkedelements.", of invoice = ".$object_total.", egality is ".json_encode($totalonlinkedelements == $object_total));
					if ($this->shouldClassify($conf, $totalonlinkedelements, (float) $object_total)) {
						foreach ($object->linkedObjects['propal'] as $element) {
							/** @var Propal $element */
							$ret = $element->classifyBilled($user);
							if ($ret < 0) {
								$this->setErrorsFromObject($element);
							}
						}
					}
				}
			}

			// Set shipment to "Closed" if WORKFLOW_SHIPPING_CLASSIFY_CLOSED_INVOICE is set (deprecated, has been replaced with WORKFLOW_SHIPPING_CLASSIFY_BILLED_INVOICE instead))
			if (isModEnabled("shipping") && !empty($conf->workflow->enabled) && getDolGlobalString('WORKFLOW_SHIPPING_CLASSIFY_CLOSED_INVOICE')) {
				$object->fetchObjectLinked(0, 'shipping', $object->id, $object->element);
				if (!empty($object->linkedObjects['shipping'])) {
					$totalonlinkedelements = 0;
					foreach ($object->linkedObjects['shipping'] as $element) {
						/** @var Expedition $element */
						if ($element->statut == Expedition::STATUS_VALIDATED) {
							$totalonlinkedelements += $element->total_ht;
						}
					}
					dol_syslog("Amount of linked shipment = ".$totalonlinkedelements.", of invoice = ".$object->total_ht.", egality is ".json_encode($totalonlinkedelements == $object->total_ht), LOG_DEBUG);
					if (price2num($totalonlinkedelements, 'MT') == price2num($object->total_ht, 'MT')) {
						foreach ($object->linkedObjects['shipping'] as $element) {
							/** @var Expedition $element */
							$ret = $element->setClosed();
							$this->errors = $element->errors;
							if ($ret < 0) {
								return (int) $ret;
							}
						}
					}
				}
			}

			if (isModEnabled("shipping") && !empty($conf->workflow->enabled) && getDolGlobalString('WORKFLOW_SHIPPING_CLASSIFY_BILLED_INVOICE')) {
				$object->fetchObjectLinked(0, 'shipping', $object->id, $object->element);
				if (!empty($object->linkedObjects['shipping'])) {
					$totalonlinkedelements = 0;
					foreach ($object->linkedObjects['shipping'] as $element) {
						/** @var Expedition $element */
						if ($element->status == Expedition::STATUS_VALIDATED || $element->status == Expedition::STATUS_CLOSED) {
							$totalonlinkedelements += $element->total_ht;
							// A standalone shipment (without source order) has no price, so its amount is always 0 and can't
							// be compared with the invoice: it is classified billed by the validation of an invoice linked to it.
							if (empty($element->origin_id) && empty($element->billed)) {
								$ret = $element->setBilled();
								if ($ret < 0) {
									return (int) $ret;
								}
							}
						}
					}
					dol_syslog("Amount of linked shipment = ".$totalonlinkedelements.", of invoice = ".$object->total_ht.", egality is ".json_encode($totalonlinkedelements == $object->total_ht), LOG_DEBUG);
					if (price2num($totalonlinkedelements, 'MT') == price2num($object->total_ht, 'MT')) {
						foreach ($object->linkedObjects['shipping'] as $element) {
							/** @var Expedition $element */
							$ret = $element->setBilled();
							if ($ret < 0) {
								return (int) $ret;
							}
						}
					}
				}
			}

			// First classify billed the order to allow the proposal classify process
			if (isModEnabled('order') && isModEnabled('workflow') && getDolGlobalString('WORKFLOW_SUM_INVOICES_AMOUNT_CLASSIFY_BILLED_ORDER')) {
				$object->fetchObjectLinked(0, 'commande', $object->id, $object->element);
				if (!empty($object->linkedObjects['commande']) && count($object->linkedObjects['commande']) == 1) {	// If the invoice has only 1 source order
					$orderLinked = reset($object->linkedObjects['commande']);
					$orderLinked->fetchObjectLinked($orderLinked->id, $orderLinked->element);
					if (count($orderLinked->linkedObjects['facture']) >= 1) {
						$totalHTInvoices = 0;
						$areAllInvoicesValidated = true;
						$use_multicurrency = (!empty($orderLinked->multicurrency_code) && $orderLinked->multicurrency_code != $conf->currency);
						foreach ($orderLinked->linkedObjects['facture'] as $key => $invoice) {
							/** @var Facture $invoice */
							if ($invoice->status == Facture::STATUS_VALIDATED || $invoice->status == Facture::STATUS_CLOSED || $object->id == $invoice->id) {
								if ($use_multicurrency && !empty($invoice->multicurrency_code) && $invoice->multicurrency_code == $orderLinked->multicurrency_code) {
									$totalHTInvoices += (float) $invoice->multicurrency_total_ht;
								} else {
									$totalHTInvoices += (float) $invoice->total_ht;
								}
							} else {
								$areAllInvoicesValidated = false;
								break;
							}
						}
						if ($areAllInvoicesValidated) {
							$order_total = ($use_multicurrency ? $orderLinked->multicurrency_total_ht : $orderLinked->total_ht);
							$isSameTotal = (price2num($totalHTInvoices, 'MT') == price2num($order_total, 'MT'));
							dol_syslog("Amount of linked invoices = ".$totalHTInvoices.", of order = ".$order_total.", isSameTotal = ".(string) $isSameTotal, LOG_DEBUG);
							if ($isSameTotal) {
								$ret = $orderLinked->classifyBilled($user);
								if ($ret < 0) {
									return $ret;
								}
							}
						}
					}
				}
			}
			return $ret;
		}

		// classify billed order & billed proposal
		if ($action == 'BILL_SUPPLIER_VALIDATE') {
			dol_syslog("Trigger '".$this->name."' for action '$action' launched by ".__FILE__.". id=".$object->id);

			// Firstly, we set to purchase order to "Billed" if WORKFLOW_INVOICE_AMOUNT_CLASSIFY_BILLED_SUPPLIER_ORDER is set.
			// After we will set proposals
			if ((isModEnabled("supplier_order") || isModEnabled("supplier_invoice")) && getDolGlobalString('WORKFLOW_INVOICE_AMOUNT_CLASSIFY_BILLED_SUPPLIER_ORDER')) {
				$object->fetchObjectLinked(0, 'order_supplier', $object->id, $object->element);
				if (!empty($object->linkedObjects['order_supplier'])) {
					$totalonlinkedelements = 0;
					$totalonlinkedelements_multicurrency = 0;
					$samemulticurrencycode = true;
					foreach ($object->linkedObjects['order_supplier'] as $element) {
						/** @var CommandeFournisseur $element */
						if ($element->status == CommandeFournisseur::STATUS_ACCEPTED || $element->status == CommandeFournisseur::STATUS_ORDERSENT || $element->status == CommandeFournisseur::STATUS_RECEIVED_PARTIALLY || $element->statut == CommandeFournisseur::STATUS_RECEIVED_COMPLETELY) {
							$totalonlinkedelements += $element->total_ht;
							$totalonlinkedelements_multicurrency += $element->multicurrency_total_ht;
							$samemulticurrencycode = $samemulticurrencycode && ($element->multicurrency_code == $object->multicurrency_code);
						}
					}
					dol_syslog("Amount of linked orders = ".$totalonlinkedelements.", of invoice = ".$object->total_ht.", egality is ".json_encode($totalonlinkedelements == $object->total_ht));
					if ($this->shouldClassify($conf, $totalonlinkedelements, (float) $object->total_ht)
						|| ($samemulticurrencycode && !empty($object->multicurrency_total_ht) && $this->shouldClassify($conf, $totalonlinkedelements_multicurrency, (float) $object->multicurrency_total_ht))) {
						foreach ($object->linkedObjects['order_supplier'] as $element) {
							/** @var CommandeFournisseur $element */
							$ret = $element->classifyBilled($user);
							if ($ret < 0) {
								return $ret;
							}
						}
					}
				}
			}

			// Secondly, we set to linked Proposal to "Billed" if WORKFLOW_SUPPLIER_INVOICE_CLASSIFY_BILLED_SUPPLIER_PROPOSAL is set.
			if (isModEnabled('supplier_proposal') && getDolGlobalString('WORKFLOW_SUPPLIER_INVOICE_CLASSIFY_BILLED_SUPPLIER_PROPOSAL')) {
				$object->fetchObjectLinked(0, 'supplier_proposal', $object->id, $object->element);
				if (!empty($object->linkedObjects['supplier_proposal'])) {
					$totalonlinkedelements = 0;
					$use_multicurrency = (!empty($object->multicurrency_code) && $object->multicurrency_code != $conf->currency);
					foreach ($object->linkedObjects['supplier_proposal'] as $element) {
						/** @var SupplierProposal $element */
						if ($element->status == SupplierProposal::STATUS_SIGNED || $element->status == SupplierProposal::STATUS_CLOSE) {
							if ($use_multicurrency && !empty($element->multicurrency_code) && $element->multicurrency_code == $object->multicurrency_code) {
								$totalonlinkedelements += $element->multicurrency_total_ht;
							} else {
								$totalonlinkedelements += $element->total_ht;
							}
						}
					}
					$object_total = ($use_multicurrency ? $object->multicurrency_total_ht : $object->total_ht);
					dol_syslog("Amount of linked supplier proposals = ".$totalonlinkedelements.", of supplier invoice = ".$object_total.", egality is ".json_encode($totalonlinkedelements == $object_total));
					if ($this->shouldClassify($conf, $totalonlinkedelements, (float) $object_total)) {
						foreach ($object->linkedObjects['supplier_proposal'] as $element) {
							/** @var SupplierProposal $element */
							$ret = $element->classifyBilled($user);
							if ($ret < 0) {
								return $ret;
							}
						}
					}
				}
			}

			// Set reception to "Closed" if WORKFLOW_RECEPTION_CLASSIFY_CLOSED_INVOICE is set (deprecated, WORKFLOW_RECEPTION_CLASSIFY_BILLED_INVOICE instead))
			/*
			if (isModEnabled("reception") && !empty($conf->workflow->enabled) && !empty($conf->global->WORKFLOW_RECEPTION_CLASSIFY_CLOSED_INVOICE)) {
				$object->fetchObjectLinked('', 'reception', $object->id, $object->element);
				if (!empty($object->linkedObjects['reception'])) {
					$totalonlinkedelements = 0;
					foreach ($object->linkedObjects['reception'] as $element) {
						if ($element->statut == Reception::STATUS_VALIDATED || $element->statut == Reception::STATUS_CLOSED) {
							$totalonlinkedelements += $element->total_ht;
						}
					}
					dol_syslog("Amount of linked reception = ".$totalonlinkedelements.", of invoice = ".$object->total_ht.", egality is ".((string) $totalonlinkedelements == (string) $object->total_ht), LOG_DEBUG);
					if ( (string) $totalonlinkedelements == (string) $object->total_ht) {
						foreach ($object->linkedObjects['reception'] as $element) {
							$ret = $element->setClosed();
							if ($ret < 0) {
								return $ret;
							}
						}
					}
				}
			}
			*/

			// Then set reception to "Billed" if WORKFLOW_RECEPTION_CLASSIFY_BILLED_INVOICE is set
			if (isModEnabled("reception") && !empty($conf->workflow->enabled) && getDolGlobalString('WORKFLOW_RECEPTION_CLASSIFY_BILLED_INVOICE')) {
				$object->fetchObjectLinked(0, 'reception', $object->id, $object->element);
				if (!empty($object->linkedObjects['reception'])) {
					$totalonlinkedelements = 0;
					foreach ($object->linkedObjects['reception'] as $element) {
						/** @var Reception $element */
						if ($element->status == Reception::STATUS_VALIDATED || $element->status == Reception::STATUS_CLOSED) {
							$totalonlinkedelements += $element->total_ht;
						}
					}
					dol_syslog("Amount of linked reception = ".$totalonlinkedelements.", of invoice = ".$object->total_ht.", egality is ".json_encode($totalonlinkedelements == $object->total_ht), LOG_DEBUG);
					if ($totalonlinkedelements == $object->total_ht) {
						foreach ($object->linkedObjects['reception'] as $element) {
							/** @var Reception $element */
							$ret = $element->setBilled();
							if ($ret < 0) {
								$this->setErrorsFromObject($element);
								return $ret;
							}
						}
					}
				}
			}

			return $ret;
		}

		// Invoice classify billed order
		if ($action == 'BILL_PAYED') {
			dol_syslog("Trigger '".$this->name."' for action '$action' launched by ".__FILE__.". id=".$object->id);

			if (isModEnabled('order') && getDolGlobalString('WORKFLOW_INVOICE_CLASSIFY_BILLED_ORDER')) {
				$object->fetchObjectLinked(0, 'commande', $object->id, $object->element);
				if (!empty($object->linkedObjects['commande'])) {
					$totalonlinkedelements = 0;
					$use_multicurrency = (!empty($object->multicurrency_code) && $object->multicurrency_code != $conf->currency);
					foreach ($object->linkedObjects['commande'] as $element) {
						/** @var Commande $element */
						if ($element->status == Commande::STATUS_VALIDATED || $element->status == Commande::STATUS_SHIPMENTONPROCESS || $element->status == Commande::STATUS_CLOSED) {
							if ($use_multicurrency && !empty($element->multicurrency_code) && $element->multicurrency_code == $object->multicurrency_code) {
								$totalonlinkedelements += $element->multicurrency_total_ht;
							} else {
								$totalonlinkedelements += $element->total_ht;
							}
						}
					}
					$object_total = ($use_multicurrency ? $object->multicurrency_total_ht : $object->total_ht);
					dol_syslog("Amount of linked orders = ".$totalonlinkedelements.", of invoice = ".$object_total.", egality is ".json_encode($totalonlinkedelements == $object_total));
					if ($this->shouldClassify($conf, $totalonlinkedelements, (float) $object_total)) {
						foreach ($object->linkedObjects['commande'] as $element) {
							/** @var Commande $element */
							$ret = $element->classifyBilled($user);
							if ($ret < 0) {
								$this->setErrorsFromObject($element);
							}
						}
					}
				}
				return $ret;
			}
		}

		// If we validate or close a shipment
		if (($action == 'SHIPPING_VALIDATE') || ($action == 'SHIPPING_CLOSED')) {
			dol_syslog("Trigger '".$this->name."' for action '$action' launched by ".__FILE__.". id=".$object->id);

			if (isModEnabled('order') && isModEnabled("shipping") && !empty($conf->workflow->enabled) &&
				(
					(getDolGlobalString('WORKFLOW_ORDER_CLASSIFY_SHIPPED_SHIPPING') && ($action == 'SHIPPING_VALIDATE')) ||
					(getDolGlobalString('WORKFLOW_ORDER_CLASSIFY_SHIPPED_SHIPPING_CLOSED') && ($action == 'SHIPPING_CLOSED'))
				)
			) {
				$qtyshipped = array();
				$qtyordred = array();

				// The original sale order is id in $object->origin_id
				// Find all shipments on sale order origin

				if (in_array($object->origin, array('order', 'commande')) && $object->origin_id > 0) {
					require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
					$order = new Commande($this->db);
					$ret = $order->fetch($object->origin_id);
					if ($ret < 0) {
						$this->setErrorsFromObject($order);
						return $ret;
					}
					$ret = $order->fetchObjectLinked($order->id, 'commande', null, 'shipping');
					if ($ret < 0) {
						$this->setErrorsFromObject($order);
						return $ret;
					}
					// Ids of the lines of this order. A shipment may also carry lines of another order of the same customer
					// (or be linked to several orders): only its lines that fulfil a line of this order are counted.
					$orderlineids = array();
					if (is_array($order->lines)) {
						foreach ($order->lines as $orderline) {
							$orderlineids[(int) $orderline->id] = (int) $orderline->id;
						}
					}

					//Build array of quantity shipped by product for an order
					if (is_array($order->linkedObjects) && count($order->linkedObjects) > 0) {
						foreach ($order->linkedObjects as $type => $shipping_array) {
							if ($type != 'shipping' || !is_array($shipping_array) || count($shipping_array) == 0) {
								continue;
							}
							/** @var Expedition[] $shipping_array */
							foreach ($shipping_array as $shipping) {
								if ($shipping->status <= 0 || !is_array($shipping->lines) || count($shipping->lines) == 0) {
									continue;
								}

								foreach ($shipping->lines as $shippingline) {
									if (empty($orderlineids[(int) $shippingline->fk_elementdet])) {
										continue;	// Line of another order, or free line: it ships nothing of this order
									}
									if (isset($qtyshipped[$shippingline->fk_product])) {
										$qtyshipped[$shippingline->fk_product] += $shippingline->qty;
									} else {
										$qtyshipped[$shippingline->fk_product] = $shippingline->qty;
									}
								}
							}
						}
					}

					//Build array of quantity ordered to be shipped
					if (is_array($order->lines) && count($order->lines) > 0) {
						foreach ($order->lines as $orderline) {
							// Exclude lines not qualified for shipment, similar code is found into calcAndSetStatusDispatch() for vendors
							if (!getDolGlobalString('STOCK_SUPPORTS_SERVICES') && $orderline->product_type > 0) {
								continue;
							}
							// Title and separator lines can never be shipped, so they must never be counted into the expected
							// quantities (same rule as into ExpeditionLigne::checkQtyVsOrderLine())
							if ($orderline->product_type == 9) {
								continue;
							}
							if (isset($qtyordred[$orderline->fk_product])) {
								$qtyordred[$orderline->fk_product] += $orderline->qty;
							} else {
								$qtyordred[$orderline->fk_product] = $orderline->qty;
							}
						}
					}
					//dol_syslog(var_export($qtyordred,true),LOG_DEBUG);
					//dol_syslog(var_export($qtyshipped,true),LOG_DEBUG);
					//Compare array
					$diff_array = array_diff_assoc($qtyordred, $qtyshipped);
					if (count($diff_array) == 0) {
						//No diff => mean everything is shipped
						$ret = $order->cloture($user, 0, 0);	// 0 = do not check the close permission: this is an automatic action of the workflow, the user right checked is the one on the shipment
						if ($ret < 0) {
							$this->setErrorsFromObject($order);
							return $ret;
						}
					}
				}
			}
		}

		// If we validate or close a shipment
		if ((($action == 'RECEPTION_VALIDATE') || ($action == 'RECEPTION_CLOSED')) && $object instanceof Reception) {
			dol_syslog("Trigger '".$this->name."' for action '$action' launched by ".__FILE__.". id=".$object->id);

			if ((isModEnabled("fournisseur") || isModEnabled("supplier_order")) && isModEnabled("reception") && isModEnabled('workflow') &&
				(
					(getDolGlobalString('WORKFLOW_ORDER_CLASSIFY_RECEIVED_RECEPTION') && ($action == 'RECEPTION_VALIDATE')) ||
					(getDolGlobalString('WORKFLOW_ORDER_CLASSIFY_RECEIVED_RECEPTION_CLOSED') && ($action == 'RECEPTION_CLOSED'))
				)
			) {
				$qtyshipped = array();
				$qtyordred = array();

				// The original purchase order is id in $object->origin_id
				// Find all reception on purchase order origin

				if (in_array($object->origin, array('order_supplier', 'supplier_order', 'commandeFournisseur')) && $object->origin_id > 0) {
					require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.commande.class.php';
					$order = new CommandeFournisseur($this->db);
					$ret = $order->fetch($object->origin_id);
					if ($ret < 0) {
						$this->setErrorsFromObject($order);
						return $ret;
					}
					$ret = $order->fetchObjectLinked($order->id, $order->element, null, 'reception');
					if ($ret < 0) {
						$this->setErrorsFromObject($order);
						return $ret;
					}

					// Ids of the lines of this purchase order. A reception may also carry lines of another purchase order of the
					// same supplier (or be linked to several orders): only its lines that receive a line of this order are counted.
					$orderlineids = array();
					if (is_array($order->lines)) {
						foreach ($order->lines as $orderline) {
							$orderlineids[(int) $orderline->id] = (int) $orderline->id;
						}
					}

					// Build array of quantity received by product for a purchase order
					if (is_array($order->linkedObjects) && count($order->linkedObjects) > 0) {
						foreach ($order->linkedObjects as $type => $shipping_array) {
							if ($type != 'reception' || !is_array($shipping_array) || count($shipping_array) == 0) {
								continue;
							}

							/** @var Reception[] $shipping_array */
							foreach ($shipping_array as $shipping) {
								// A draft reception has received nothing yet
								if ($shipping->status <= 0 || !is_array($shipping->lines) || count($shipping->lines) == 0) {
									continue;
								}

								foreach ($shipping->lines as $shippingline) {
									if (empty($orderlineids[(int) $shippingline->fk_elementdet])) {
										continue;	// Line of another purchase order, or free line: it receives nothing of this order
									}
									if (isset($qtyshipped[$shippingline->fk_product])) {
										$qtyshipped[$shippingline->fk_product] += $shippingline->qty;
									} else {
										$qtyshipped[$shippingline->fk_product] = $shippingline->qty;
									}
								}
							}
						}
					}

					// Build array of quantity ordered to be received
					if (is_array($order->lines) && count($order->lines) > 0) {
						foreach ($order->lines as $orderline) {
							// Exclude lines not qualified for shipment, similar code is found into calcAndSetStatusDispatch() for vendors
							if (!getDolGlobalString('STOCK_SUPPORTS_SERVICES') && $orderline->product_type > 0) {
								continue;
							}
							// Title and separator lines can never be received, so they must never be counted into the expected
							// quantities (same rule as into ExpeditionLigne::checkQtyVsOrderLine())
							if ($orderline->product_type == 9) {
								continue;
							}
							if (isset($qtyordred[$orderline->fk_product])) {
								$qtyordred[$orderline->fk_product] += $orderline->qty;
							} else {
								$qtyordred[$orderline->fk_product] = $orderline->qty;
							}
						}
					}
					//dol_syslog(var_export($qtyordred,true),LOG_DEBUG);
					//dol_syslog(var_export($qtyshipped,true),LOG_DEBUG);
					//Compare array
					$diff_array = array_diff_assoc($qtyordred, $qtyshipped);
					if (count($diff_array) == 0) {
						//No diff => mean everything is received
						$ret = $order->setStatut(CommandeFournisseur::STATUS_RECEIVED_COMPLETELY, null, '', 'SUPPLIER_ORDER_CLOSE');
						if ($ret < 0) {
							$this->setErrorsFromObject($order);
							return $ret;
						}
					}
				}
			}
		}

		if ($action == 'TICKET_CREATE' && $object instanceof Ticket) {
			dol_syslog("Trigger '".$this->name."' for action '$action' launched by ".__FILE__.". id=".$object->id);
			// Auto link ticket to contract
			if (isModEnabled('contract') && isModEnabled('ticket') && isModEnabled('workflow') && getDolGlobalString('WORKFLOW_TICKET_LINK_CONTRACT') && getDolGlobalString('TICKET_PRODUCT_CATEGORY') && !empty($object->fk_soc)) {
				$societe = new Societe($this->db);
				$company_ids = (!getDolGlobalString('WORKFLOW_TICKET_USE_PARENT_COMPANY_CONTRACTS')) ? [$object->fk_soc] : $societe->getParentsForCompany($object->fk_soc, [$object->fk_soc]);
				require_once DOL_DOCUMENT_ROOT.'/contrat/class/contrat.class.php';
				$contrat = new Contrat($this->db);
				$number_contracts_found = 0;
				foreach ($company_ids as $company_id) {
					$contrat->socid = $company_id;
					$list = $contrat->getListOfContracts('all', array(Contrat::STATUS_DRAFT, Contrat::STATUS_VALIDATED), array(getDolGlobalString('TICKET_PRODUCT_CATEGORY')), array(ContratLigne::STATUS_INITIAL, ContratLigne::STATUS_OPEN));
					if (!is_array($list) || empty($list)) {
						continue;
					}
					$number_contracts_found = count($list);
					if ($number_contracts_found == 0) {
						continue;
					}

					foreach ($list as $linked_contract) {
						$object->setContract($linked_contract->id);
						// don't set '$contractid' so it is not used when creating an intervention.
					}

					if ($number_contracts_found > 1 && !defined('NOLOGIN')) {
						setEventMessages($langs->trans('TicketManyContractsLinked'), null, 'warnings');
					}
					break;
				}
				if ($number_contracts_found == 0 && !defined('NOLOGIN')) {
					setEventMessages($langs->trans('TicketNoContractFoundToLink'), null, 'mesgs');
				}
			}
			// Automatically create intervention
			if (isModEnabled('intervention') && isModEnabled('ticket') && isModEnabled('workflow') && getDolGlobalString('WORKFLOW_TICKET_CREATE_INTERVENTION')) {
				$fichinter = new Fichinter($this->db);
				$fichinter->socid = (int) $object->fk_soc;
				$fichinter->fk_project = (int) $object->fk_project;
				$fichinter->fk_contrat = (int) $object->fk_contract;

				$fichinter->user_author_id = $user->id;
				$fichinter->model_pdf = getDolGlobalString('FICHEINTER_ADDON_PDF', 'soleil');

				$fichinter->origin = $object->element;
				$fichinter->origin_type = $object->element;
				$fichinter->origin_id = $object->id;

				// Extrafields
				$extrafields = new ExtraFields($this->db);
				$extrafields->fetch_name_optionals_label($fichinter->table_element);
				$array_options = $extrafields->getOptionalsFromPost($fichinter->table_element);
				$fichinter->array_options = $array_options;

				$id = $fichinter->create($user);
				if ($id <= 0) {
					setEventMessages($fichinter->error, null, 'errors');
				}
			}
		}
		return 0;
	}

	/**
	 * @param Conf  $conf                   Dolibarr settings object
	 * @param float $totalonlinkedelements  Sum of total amounts (excl VAT) of
	 *                                      invoices linked to $object
	 * @param float $object_total_ht        The total amount (excl VAT) of the object
	 *                                      (an order, a proposal, a bill, etc.)
	 * @return bool  True if the amounts are equal (rounded on total amount)
	 *               True if the module is configured to skip the amount equality check
	 *               False otherwise.
	 */
	private function shouldClassify($conf, $totalonlinkedelements, $object_total_ht)
	{
		// if the configuration allows unmatching amounts, allow classification anyway
		if (getDolGlobalString('WORKFLOW_CLASSIFY_IF_AMOUNTS_ARE_DIFFERENTS')) {
			return true;
		}
		// if the amount are same, allow classification, else deny
		return (price2num($totalonlinkedelements, 'MT') == price2num($object_total_ht, 'MT'));
	}
}
