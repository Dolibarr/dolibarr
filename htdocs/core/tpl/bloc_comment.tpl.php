<?php
/* Copyright (C) 2024-2025  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 2026		MDW						<mdeweerd@users.noreply.github.com>
 */

/**
 * @var CommonObject $object
 * @var int $commentWrite
 * @var int $commentDelete
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 *
 * @var string $action
 * @var string $withproject
 * @var int $withproject
 * @var int $id
 * @var string $idcomment
 */
'
@phan-var-force CommonObject $object
@phan-var-force string $action
@phan-var-force string $withproject
@phan-var-force int $withproject
@phan-var-force int $id
@phan-var-force string $idcomment
@phan-var-force int $commentWrite
@phan-var-force int $commentDelete
';

// Protection to avoid direct call of template
if (empty($conf) || !is_object($conf)) {
	print "Error, template page can't be called as URL";
	exit(1);
}

// Require
require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/doleditor.class.php';


// Vars
$userstatic = new User($db);
$varpage = empty($contextpage) ? $_SERVER["PHP_SELF"] : $contextpage;
$commentWrite = isset($commentWrite) ? (int) $commentWrite : 0;
$commentDelete = isset($commentDelete) ? (int) $commentDelete : 0;


// Add comment
print '<br>';
print '<div id="comment">';
if ($commentWrite > 0) {
	print '<form method="POST" action="'.$varpage.'?id='.$object->id.'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="addcomment">';
	print '<input type="hidden" name="id" value="'.$object->id.'">';
	print '<input type="hidden" name="comment_element_type" value="'.$object->element.'">';
	print '<input type="hidden" name="withproject" value="'.$withproject.'">';
}

print '<table class="noborder nohover centpercent">';

print '<tr class="liste_titre">';
print '<td width="25%">'.$langs->trans("Comments").'</td>';
print '<td width="25%"></td>';
print '<td width="25%"></td>';
print '<td width="25%"></td>';
print "</tr>\n";

if ($action !== 'editcomment' && $commentWrite > 0) {
	print '<tr class="oddeven">';

	// Description
	print '<td colspan="3">';

	$desc = GETPOST('comment_description');

	$doleditor = new DolEditor('comment_description', $desc, '', 80, 'dolibarr_notes', 'In', false, true, true, ROWS_3, '100%');
	print $doleditor->Create(1);

	print '</td>';

	print '<td class="center">';
	print '<input type="submit" class="button button-add" value="'.$langs->trans("Add").'">';
	print '</td></tr>';
}

print '</table>';
if ($commentWrite > 0) {
	print '</form>';
}

// List of comments
if (!empty($object->comments)) {
	// Default color for current user
	$TColors = array($user->id => array('bgcolor' => 'efefef', 'color' => '555'));
	$first = true;
	foreach ($object->comments as $comment) {
		$fk_user = $comment->fk_user_author;
		$userstatic->fetch($fk_user);

		if (empty($TColors[$fk_user])) {
			$bgcolor = randomColor(180, 240);
			if (!empty($userstatic->color)) {
				$bgcolor = $userstatic->color;
			}
			$color = (colorIsLight($bgcolor)) ? '555' : 'fff';
			$TColors[$fk_user] = array('bgcolor' => $bgcolor, 'color' => $color);
		}
		print '<div class="width100p" style="color:#'.$TColors[$fk_user]['color'].'">';
		if ($fk_user != $user->id) {
			print '<div class="width25p float">&nbsp;</div>';
		}

		print '<div class="width75p float comment comment-table" style="background-color:#'.$TColors[$fk_user]['bgcolor'].'">';
		print '<div class="comment-info comment-cell">';
		if (!empty($user->photo)) {
			print Form::showphoto('userphoto', $userstatic, 80, 0, 0, '', 'small', 0, 1).'<br>';
		}
		print $langs->trans('User').' : '.$userstatic->getNomUrl().'<br>';
		print $langs->trans('Date').' : '.dol_print_date($comment->datec, 'dayhoursec');
		print '</div>'; // End comment-info

		print '<div class="comment-cell comment-right">';
		print '<div class="comment-table width100p">';

		if ($action === 'editcomment' && $comment->id == $idcomment && $commentWrite > 0) {
			print '<form method="POST" action="'.$varpage.'?id='.$object->id.'">';
			print '<input type="hidden" name="token" value="'.newToken().'">';
			print '<input type="hidden" name="action" value="updatecomment">';
			print '<input type="hidden" name="id" value="'.$object->id.'">';
			print '<input type="hidden" name="idcomment" value="'.$idcomment.'">';
			print '<input type="hidden" name="withproject" value="'.$withproject.'">';
		}

		print '<div class="comment-description comment-cell">';
		if ($action === 'editcomment' && $comment->id == $idcomment && $commentWrite > 0) {
			$doleditor = new DolEditor('comment_description', $comment->description, '', 80, 'dolibarr_notes', 'In', false, true, true, ROWS_3, '100%');
			print $doleditor->Create(1);
		} else {
			print $comment->description;
		}
		print '</div>'; // End comment-description

		if ($action === 'editcomment' && $comment->id == $idcomment && $commentWrite > 0) {
			print '<input name="update" type="submit" class="button" value="'.$langs->trans("Update").'">';
			print '<input name="cancel" type="submit" class="button button-cancel" value="'.$langs->trans("Cancel").'">';

			print '</form>';
		} else {
			if ($commentWrite > 0) {
				print '<a class="comment-edit comment-cell" href="'.$varpage.'?action=editcomment&token='.newToken().'&id='.$id.'&withproject=1&idcomment='.$comment->id.'#comment" title="'.$langs->trans('Edit').'">';
				print img_picto('', 'edit');
				print '</a>';
			}
			if ($commentDelete > 0) {
				print '<a class="comment-delete comment-cell" href="'.$varpage.'?action=deletecomment&token='.newToken().'&id='.$id.'&withproject=1&idcomment='.$comment->id.'" title="'.$langs->trans('Delete').'">';
				print img_picto('', 'delete');
				print '</a>';
			}
		}

		print '</div>'; // End comment-table
		print '</div>'; // End comment-right
		print '</div>'; // End comment

		if ($fk_user == $user->id) {
			print '<div class="width25p float">&nbsp;</div>';
		}
		print '<div class="clearboth"></div>';
		print '</div>'; // end 100p

		$first = false;
	}
}

print '<br>';
print '</div>';
