<?php
/* Copyright (C) 2026 Dolibarr contributors
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file test/phpunit/EventOrganizationAttendeeContactTest.php
 * \ingroup test
 * \brief Regression tests for optional attendee contacts and independent billing.
 */

require_once __DIR__.'/CommonClassTest.class.php';
require_once DOL_DOCUMENT_ROOT.'/eventorganization/class/conferenceorboothattendee.class.php';
require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';

/**
 * Native synthetic objects are contained in CommonClassTest's rollback transaction.
 *
 * @backupGlobals disabled
 * @backupStaticAttributes enabled
 */
class EventOrganizationAttendeeContactTest extends CommonClassTest
{
	/**
	 * Enable the required modules and test policy only in process memory.
	 *
	 * @return void
	 */
	protected function setUp(): void
	{
		parent::setUp();
		global $conf, $user, $langs;
		$conf = clone $this->savconf;
		$conf->global = clone $this->savconf->global;
		$conf->modules['societe'] = 'societe';
		$conf->modules['projet'] = 'projet';
		$conf->modules['eventorganization'] = 'eventorganization';
		$conf->global->PROJECT_THIRDPARTY_REQUIRED = 0;
		$conf->global->EVENTORGANIZATION_FILTERATTENDEES_CAT = 0;
		$conf->global->EVENTORGANIZATION_FILTERATTENDEES_TYPE = '-1';
		$conf->global->MAIN_DISABLE_ALL_MAILS = 1;
		$langs = clone $this->savlangs;
		$langs->load('eventorganization');
		$user = $this->actor();
	}

	/**
	 * Restore globals without persisting the test configuration.
	 *
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf, $user, $langs;
		$conf = $this->savconf;
		$user = $this->savuser;
		$langs = $this->savlangs;
		parent::tearDown();
	}

	/**
	 * Build an internal actor with explicit rights, without creating a real user.
	 *
	 * @return User
	 */
	private function actor()
	{
		$actor = clone $this->savuser;
		$actor->admin = 0;
		$actor->socid = 0;
		$actor->status = User::STATUS_ENABLED;
		$actor->rights = new stdClass();
		$actor->rights->projet = (object) array('lire' => 1, 'creer' => 1, 'all' => (object) array('lire' => 1, 'creer' => 1));
		$actor->rights->societe = (object) array('lire' => 1, 'client' => (object) array('voir' => 1), 'contact' => (object) array('lire' => 1, 'creer' => 1, 'supprimer' => 1));
		return $actor;
	}

	/**
	 * @return Project Synthetic public organized event
	 */
	private function project()
	{
		global $db, $user;
		$project = new Project($db);
		$project->ref = uniqid('TU-ATTC-P-');
		$project->title = 'Attendee contact regression event';
		$project->public = 1;
		$project->usage_organize_event = 1;
		$this->assertGreaterThan(0, $project->create($user, 1), $project->errorsToString());
		return $project;
	}

	/**
	 * @return Societe Synthetic active customer
	 */
	private function company()
	{
		global $db, $user;
		$company = new Societe($db);
		$company->name = uniqid('TU-ATTC-Company-');
		$company->client = 1;
		$company->code_client = uniqid('TU-ATTC-');
		$company->status = 1;
		$this->assertGreaterThan(0, $company->create($user, 1), $company->errorsToString());
		return $company;
	}

	/**
	 * @param int    $socid    Optional employer
	 * @param string $lastname Optional synthetic last name
	 * @return Contact
	 */
	private function contact($socid = 0, $lastname = '')
	{
		global $db, $user;
		$contact = new Contact($db);
		$contact->firstname = 'Fixture';
		$contact->lastname = $lastname !== '' ? $lastname : uniqid('TU-ATTC-Contact-');
		$contact->email = uniqid('attendee-').'@example.invalid';
		$contact->socid = $socid;
		$contact->priv = 0;
		$contact->status = 1;
		$this->assertGreaterThan(0, $contact->create($user, 1), $contact->errorsToString());
		return $contact;
	}

	/**
	 * Prepare, but do not save, a manual registration.
	 *
	 * @param Project $project Parent event
	 * @param int     $contact Optional contact ID
	 * @param int     $payer   Optional independent payer
	 * @return ConferenceOrBoothAttendee
	 */
	private function attendee(Project $project, $contact = 0, $payer = 0)
	{
		global $db;
		$attendee = new ConferenceOrBoothAttendee($db);
		$attendee->ref = uniqid('TU-ATTC-A-');
		$attendee->fk_project = $project->id;
		$attendee->fk_contact = $contact;
		$attendee->fk_soc = $payer;
		$attendee->firstname = 'Manual first name';
		$attendee->lastname = 'Manual last name';
		$attendee->email = uniqid('registration-').'@example.invalid';
		$attendee->date_subscription = dol_now();
		$attendee->status = ConferenceOrBoothAttendee::STATUS_VALIDATED;
		return $attendee;
	}

	/**
	 * Read persisted values instead of relying on the in-memory object.
	 *
	 * @param int $id Attendee ID
	 * @return stdClass
	 */
	private function stored($id)
	{
		global $db;
		$resql = $db->query('SELECT fk_contact, fk_soc, firstname, lastname, email, status FROM '.$db->prefix().'eventorganization_conferenceorboothattendee WHERE rowid = '.((int) $id));
		$this->assertNotFalse($resql);
		$row = $db->fetch_object($resql);
		$db->free($resql);
		$this->assertNotFalse($row);
		return $row;
	}

	/**
	 * @return void
	 */
	public function testStandaloneAndIndependentBillingSnapshots()
	{
		global $user, $db;
		$project = $this->project();
		$withoutContacts = $this->actor();
		$withoutContacts->rights->societe->contact->lire = 0;
		$standalone = $this->attendee($project);
		$this->assertGreaterThan(0, $standalone->create($withoutContacts, 1), $standalone->errorsToString());
		$this->assertSame(null, $this->stored($standalone->id)->fk_contact);
		$this->assertSame(array(), $standalone->getEligibleContacts($withoutContacts));
		$existingContact = $this->contact();
		$manualMatch = $this->attendee($project);
		$manualMatch->email = $existingContact->email;
		$this->assertGreaterThan(0, $manualMatch->create($withoutContacts, 1));
		$this->assertSame(null, $this->stored($manualMatch->id)->fk_contact);

		$employer = $this->company();
		$payer = $this->company();
		$ids = array();
		for ($i = 0; $i < 3; $i++) {
			$contact = $this->contact($employer->id);
			$attendee = $this->attendee($project, $contact->id, $payer->id);
			$email = $attendee->email;
			$this->assertGreaterThan(0, $attendee->create($user, 1), $attendee->errorsToString());
			$row = $this->stored($attendee->id);
			$this->assertEquals($contact->id, $row->fk_contact);
			$this->assertEquals($payer->id, $row->fk_soc);
			$this->assertSame('Manual first name', $row->firstname);
			$this->assertSame($email, $row->email);
			$ids[] = (int) $row->fk_contact;
		}
		$this->assertCount(3, array_unique($ids));
		$attendee->firstname = 'Edited registration';
		$this->assertGreaterThan(0, $attendee->update($user, 1));
		$reloaded = new Contact($db);
		$this->assertGreaterThan(0, $reloaded->fetch($contact->id));
		$this->assertSame('Fixture', $reloaded->firstname);
		$this->assertSame('Edited registration', $this->stored($attendee->id)->firstname);
	}

	/**
	 * @return void
	 */
	public function testSwitchClearCloneAndUnrelatedPublicUpdate()
	{
		global $db, $user, $extrafields;
		$project = $this->project();
		$first = $this->contact();
		$second = $this->contact();
		$attendee = $this->attendee($project, $first->id);
		$this->assertGreaterThan(0, $attendee->create($user, 1), $attendee->errorsToString());
		$anonymous = new User($db);
		$attendee->lastname = 'Public registration edit';
		$this->assertGreaterThan(0, $attendee->update($anonymous, 1), $attendee->errorsToString());
		$this->assertEquals($first->id, $this->stored($attendee->id)->fk_contact);
		$attendee->fk_contact = null;
		$this->assertLessThan(0, $attendee->update($anonymous, 1));
		$this->assertEquals($first->id, $this->stored($attendee->id)->fk_contact);
		$attendee->fk_contact = $second->id;
		$this->assertGreaterThan(0, $attendee->update($user, 1));
		$this->assertEquals($second->id, $this->stored($attendee->id)->fk_contact);
		$extrafields = new ExtraFields($db);
		$clone = $attendee->createFromClone($user, $attendee->id);
		$this->assertInstanceOf(ConferenceOrBoothAttendee::class, $clone);
		$this->assertEquals($second->id, $this->stored($clone->id)->fk_contact);
		$attendee->fk_contact = null;
		$this->assertGreaterThan(0, $attendee->update($user, 1));
		$this->assertSame(null, $this->stored($attendee->id)->fk_contact);
		$this->assertSame('Public registration edit', $this->stored($attendee->id)->lastname);
	}

	/**
	 * An existing payer and snapshots survive later contact or billing-policy changes.
	 *
	 * @return void
	 */
	public function testHistoricalDataAndMissingContactEmail()
	{
		global $db, $user, $conf;
		$project = $this->project();
		$payer = $this->company();
		$contact = $this->contact();
		$this->assertNotFalse($db->query('UPDATE '.$db->prefix().'socpeople SET email = NULL WHERE rowid = '.((int) $contact->id)));
		$attendee = $this->attendee($project, 0, $payer->id);
		$this->assertGreaterThan(0, $attendee->create($user, 1));
		$conf->global->EVENTORGANIZATION_FILTERATTENDEES_TYPE = '2';
		$attendee->fk_contact = $contact->id;
		$this->assertGreaterThan(0, $attendee->update($user, 1), $attendee->errorsToString());
		$row = $this->stored($attendee->id);
		$this->assertEquals($payer->id, $row->fk_soc);
		$this->assertSame($attendee->email, $row->email);
		$this->assertNotFalse($db->query('UPDATE '.$db->prefix().'socpeople SET firstname = \'Changed contact\', statut = 0 WHERE rowid = '.((int) $contact->id)));
		$reloaded = new ConferenceOrBoothAttendee($db);
		$this->assertGreaterThan(0, $reloaded->fetch($attendee->id));
		$reloaded->status = ConferenceOrBoothAttendee::STATUS_USED;
		$withoutContacts = $this->actor();
		$withoutContacts->rights->societe->contact->lire = 0;
		$this->assertGreaterThan(0, $reloaded->update($withoutContacts, 1));
		$row = $this->stored($attendee->id);
		$this->assertSame('Manual first name', $row->firstname);
		$this->assertEquals($contact->id, $row->fk_contact);
		$this->assertEquals(ConferenceOrBoothAttendee::STATUS_USED, $row->status);
		$records = $reloaded->fetchAll('', '', 1, 0, '(t.rowid:=:'.((int) $attendee->id).')');
		$this->assertEquals($contact->id, $records[$attendee->id]->fk_contact);
		unset($conf->modules['societe']);
		$this->assertSame(array(), $reloaded->getEligibleContacts($user));
		$this->assertGreaterThan(0, $reloaded->update($user, 1));
	}

	/**
	 * @return void
	 */
	public function testContactEligibilityAndRejectedWrites()
	{
		global $db, $user, $conf;
		$project = $this->project();
		$contact = $this->contact();
		$probe = $this->attendee($project, $contact->id);
		$reader = $this->actor();
		$reader->rights->societe->contact->creer = 0;
		$this->assertArrayHasKey($contact->id, $probe->getEligibleContacts($reader, '', $contact->id));
		$this->assertGreaterThan(0, $probe->create($reader, 1));
		foreach (array(-1, 'invalid', '1.5', '99999999999999999999999999', 2147483647) as $invalid) {
			$bad = $this->attendee($project);
			$bad->fk_contact = $invalid;
			$this->assertLessThan(0, $bad->create($user, 1));
			$this->assertEmpty($bad->id);
		}
		foreach (array('priv' => 1, 'statut' => 0, 'entity' => (int) $conf->entity + 10000) as $column => $value) {
			$restricted = $this->contact();
			$this->assertNotFalse($db->query('UPDATE '.$db->prefix().'socpeople SET '.$column.' = '.((int) $value).' WHERE rowid = '.((int) $restricted->id)));
			$this->assertSame(array(), $probe->getEligibleContacts($user, '', $restricted->id));
			$bad = $this->attendee($project, $restricted->id);
			$this->assertLessThan(0, $bad->create($user, 1));
			$this->assertEmpty($bad->id);
		}
		foreach (array('read', 'write', 'inactive', 'external') as $restriction) {
			$actor = $this->actor();
			if ($restriction === 'read') {
				$actor->rights->societe->contact->lire = 0;
			} elseif ($restriction === 'write') {
				$actor->rights->projet->creer = 0;
			} elseif ($restriction === 'inactive') {
				$actor->status = 0;
			} else {
				$actor->socid = $this->company()->id;
			}
			$bad = $this->attendee($project, $contact->id);
			$this->assertSame(array(), $bad->getEligibleContacts($actor));
			$this->assertLessThan(0, $bad->create($actor, 1));
		}
		$company = $this->company();
		$assigned = $this->contact($company->id);
		$salesperson = $this->actor();
		$salesperson->rights->societe->client->voir = 0;
		$this->assertSame(array(), $probe->getEligibleContacts($salesperson, '', $assigned->id));
		$this->assertArrayHasKey($contact->id, $probe->getEligibleContacts($salesperson, '', $contact->id));
		$this->assertNotFalse($db->query('INSERT INTO '.$db->prefix().'societe_commerciaux (fk_soc, fk_user) VALUES ('.((int) $company->id).', '.((int) $salesperson->id).')'));
		$this->assertArrayHasKey($assigned->id, $probe->getEligibleContacts($salesperson, '', $assigned->id));
		$privateProject = $this->project();
		$this->assertNotFalse($db->query('UPDATE '.$db->prefix().'projet SET public = 0 WHERE rowid = '.((int) $privateProject->id)));
		$projectRestricted = $this->actor();
		$projectRestricted->id = 2147483647;
		$projectRestricted->rights->projet->all->lire = 0;
		$bad = $this->attendee($privateProject, $contact->id);
		$this->assertLessThan(0, $bad->create($projectRestricted, 1));
		$this->assertEmpty($bad->id);
		$bad = $this->attendee($project, $contact->id);
		$bad->fk_actioncomm = 2147483647;
		$this->assertLessThan(0, $bad->create($user, 1));
		$this->assertEmpty($bad->id);
	}

	/**
	 * @return void
	 */
	public function testBoundedSearchAndCompanySuggestionFilters()
	{
		global $db, $user, $conf;
		$project = $this->project();
		$probe = $this->attendee($project);
		$prefix = uniqid('BoundedAttendeeContact');
		for ($i = 0; $i < 22; $i++) {
			$this->contact(0, $prefix.' '.$i);
		}
		$this->assertCount(20, $probe->getEligibleContacts($user, $prefix));
		$this->assertCount(2, $probe->getEligibleContacts($user, $prefix, 0, 20));
		$company = $this->company();
		$contact = $this->contact($company->id, 'O\'Brien <synthetic>');
		$this->assertArrayHasKey($contact->id, $probe->getEligibleContacts($user, $contact->email));
		$this->assertArrayHasKey($contact->id, $probe->getEligibleContacts($user, $company->name));
		$this->assertArrayHasKey($contact->id, $probe->getEligibleContacts($user, "O'Brien"));
		$rows = $probe->getEligibleContacts($user, '', $contact->id);
		$this->assertSame('O\'Brien <synthetic>', $rows[$contact->id]->lastname);
		$suggestion = $probe->getContactCompanySuggestion($user, $company->id);
		$this->assertEquals($company->id, $suggestion['id']);
		$conf->global->EVENTORGANIZATION_FILTERATTENDEES_TYPE = '2';
		$this->assertSame(array(), $probe->getContactCompanySuggestion($user, $company->id));
		$badPayer = $this->attendee($project, $contact->id, $company->id);
		$this->assertLessThan(0, $badPayer->create($user, 1));
		$conf->global->EVENTORGANIZATION_FILTERATTENDEES_TYPE = '1';
		$category = new Categorie($db);
		$category->type = Categorie::TYPE_CUSTOMER;
		$category->label = uniqid('TU-ATTC-Category-');
		$this->assertGreaterThan(0, $category->create($user, 1), $category->errorsToString());
		$conf->global->EVENTORGANIZATION_FILTERATTENDEES_CAT = $category->id;
		$this->assertSame(array(), $probe->getContactCompanySuggestion($user, $company->id));
		$this->assertGreaterThan(0, $category->add_type($company, 'customer', 1));
		$suggestion = $probe->getContactCompanySuggestion($user, $company->id);
		$this->assertEquals($company->id, $suggestion['id']);
		$withoutCompanyRead = $this->actor();
		$withoutCompanyRead->rights->societe->lire = 0;
		$rows = $probe->getEligibleContacts($withoutCompanyRead, '', $contact->id);
		$this->assertSame('', $rows[$contact->id]->company);
		$this->assertSame(0, $rows[$contact->id]->socid);
		$this->assertSame(array(), $probe->getContactCompanySuggestion($withoutCompanyRead, $company->id));
	}

	/**
	 * @return void
	 */
	public function testDeleteAndMergePreserveRegistrationsWhenModuleDisabled()
	{
		global $conf, $user;
		$project = $this->project();
		$origin = $this->contact();
		$target = $this->contact();
		$attendee = $this->attendee($project, $origin->id);
		$this->assertGreaterThan(0, $attendee->create($user, 1), $attendee->errorsToString());
		unset($conf->modules['eventorganization']);
		$this->assertFalse(isModEnabled('eventorganization'));
		$this->assertEquals(0, $target->mergeContact($origin->id), $target->errorsToString());
		$this->assertEquals($target->id, $this->stored($attendee->id)->fk_contact);
		$this->assertGreaterThan(0, $target->delete($user, 1, 1), $target->errorsToString());
		$row = $this->stored($attendee->id);
		$this->assertSame(null, $row->fk_contact);
		$this->assertSame('Manual first name', $row->firstname);
		$this->assertSame($attendee->email, $row->email);
	}

	/**
	 * @return void
	 */
	public function testApiDoesNotIntroduceContactOperations()
	{
		global $user, $db;
		require_once DOL_DOCUMENT_ROOT.'/api/class/api_access.class.php';
		require_once DOL_DOCUMENT_ROOT.'/eventorganization/class/api_eventattendees.class.php';
		DolibarrApiAccess::$user = $user;
		$project = $this->project();
		$contact = $this->contact();
		$api = new EventAttendees();
		$id = $api->post(array('ref' => uniqid('TU-ATTC-API-'), 'fk_project' => $project->id, 'email' => 'api-fixture@example.invalid', 'date_subscription' => dol_now(), 'status' => 1, 'fk_contact' => $contact->id));
		$this->assertGreaterThan(0, $id);
		$this->assertSame(null, $this->stored($id)->fk_contact);
		$attendee = new ConferenceOrBoothAttendee($db);
		$this->assertGreaterThan(0, $attendee->fetch($id));
		$attendee->fk_contact = $contact->id;
		$this->assertGreaterThan(0, $attendee->update($user, 1));
		$api = new EventAttendees();
		$result = $api->putById($id, array('fk_contact' => null, 'firstname' => 'API snapshot'));
		$this->assertFalse(isset($result->fk_contact));
		$this->assertEquals($contact->id, $this->stored($id)->fk_contact);
		$api = new EventAttendees();
		$result = $api->putByRef($attendee->ref, array('fk_contact' => 2147483647, 'lastname' => 'API snapshot'));
		$this->assertFalse(isset($result->fk_contact));
		$this->assertEquals($contact->id, $this->stored($id)->fk_contact);
		foreach (array(array('t.fk_contact', ''), array('t.rowid', '(t.fk_contact:=:'.((int) $contact->id).')')) as $criteria) {
			$api = new EventAttendees();
			$rejected = false;
			try {
				$api->index($criteria[0], 'ASC', 10, 0, $criteria[1]);
			} catch (\Luracast\Restler\RestException $exception) {
				$rejected = true;
				$this->assertSame(403, $exception->getCode());
			}
			$this->assertTrue($rejected);
		}
	}

	/**
	 * Metadata must not silently add an export of contact identifiers.
	 *
	 * @return void
	 */
	public function testExistingExportRemainsUnchanged()
	{
		global $db;
		require_once DOL_DOCUMENT_ROOT.'/core/modules/modEventOrganization.class.php';
		$module = new modEventOrganization($db);
		foreach ($module->export_fields_array as $fields) {
			$this->assertArrayNotHasKey('t.fk_contact', $fields);
		}
	}

	/**
	 * Render the real selector, including the native popup helper's generated script.
	 *
	 * @param bool $canSelectAttendeeContact Whether contact selection is authorized
	 * @return string HTML fragment
	 */
	private function renderContactSelector($canSelectAttendeeContact = true)
	{
		global $db, $conf, $langs, $user;
		require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
		require_once DOL_DOCUMENT_ROOT.'/core/lib/html.lib.php';
		$form = new Form($db);
		$object = new ConferenceOrBoothAttendee($db);
		$attendeeContactId = 0;
		$selectedAttendeeContact = null;
		$attendeeContactPrefill = array();
		ob_start();
		include DOL_DOCUMENT_ROOT.'/eventorganization/tpl/attendee_contact.tpl.php';
		return (string) ob_get_clean();
	}

	/**
	 * The native helper embeds its close callback in a double-quoted JavaScript log message.
	 * Double quotes in our callback used to break the whole popup click handler.
	 *
	 * @return void
	 */
	public function testContactCreationPopupRendering()
	{
		global $conf, $user;
		$conf->use_javascript_ajax = 1;
		$html = $this->renderContactSelector();
		$this->assertStringContainsString('button_attendeecreatecontact', $html);
		$this->assertStringContainsString(DOL_URL_ROOT.'/contact/card.php?action=create', $html);
		$this->assertStringContainsString("jQuery('#attendee-contact').trigger('contactdialogclosed');", $html);
		$this->assertStringNotContainsString('run jsonclose = jQuery("', $html);
		$this->assertStringContainsString('id="fk_contact"', $html);
		$this->assertStringContainsString('<div class="error hideobject" id="attendee-contact-error" role="alert"></div>', $html);

		$user->rights->societe->contact->creer = 0;
		$html = $this->renderContactSelector();
		$this->assertStringNotContainsString('button_attendeecreatecontact', $html);
		$this->assertStringContainsString('id="fk_contact"', $html);
		$this->assertSame('', $this->renderContactSelector(false));
	}

	/**
	 * Non-AJAX contact creation keeps the parent form open and offers explicit search/fill.
	 *
	 * @return void
	 */
	public function testContactCreationWithoutAjax()
	{
		global $conf, $user;
		$conf->use_javascript_ajax = 0;
		$user->id = 0; // No contact lookup is needed to test the empty form's markup.
		$html = $this->renderContactSelector();
		$this->assertStringContainsString('href="'.DOL_URL_ROOT.'/contact/card.php?action=create', $html);
		$this->assertStringContainsString('target="_blank"', $html);
		$this->assertStringNotContainsString('jQuery(document).ready', $html);
		$this->assertStringContainsString('value="search" formnovalidate', $html);
		$this->assertStringContainsString('value="apply" formnovalidate', $html);
		$this->assertStringContainsString('<div class="error hideobject" id="attendee-contact-error" role="alert"></div>', $html);
	}
}
