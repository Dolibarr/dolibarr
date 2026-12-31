<?php
/* Copyright (C) 2011-2015 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2024       Frédéric France         <frederic.france@free.fr>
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
 * or see https://www.gnu.org/
 *
 * $elementype must be defined.
 */

/**
 *	\file			htdocs/core/actions_comments.inc.php
 *  \brief			Code for actions on comments pages
 */

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 *
 * @var CommonObject $object
 * @var int $commentWrite
 * @var int $commentDelete
 * @var string $contextpage
 * @var ?string $action
 * @var int $withproject
 * @var int $idcomment
 * @var int $id
 */

// Next should be define in the including php source file
'
@phan-var-force CommonObject $object
@phan-var-force ?string $action
@phan-var-force int $withproject
@phan-var-force int $idcomment
@phan-var-force int $id
@phan-var-force int $commentWrite
@phan-var-force int $commentDelete
';

require_once DOL_DOCUMENT_ROOT.'/core/class/comment.class.php';

$varpage = empty($contextpage) ? $_SERVER["PHP_SELF"] : $contextpage;
$comment = new Comment($db);
$commentWrite = isset($commentWrite) ? (int) $commentWrite : 0;
$commentDelete = isset($commentDelete) ? (int) $commentDelete : 0;

/*
 * Actions
 */

if ($action == 'addcomment') {
	if ($commentWrite <= 0) {
		accessforbidden();
	}
	$description = GETPOST('comment_description', 'restricthtml');
	if (!empty($description)) {
		$comment->description = $description;
		$comment->datec = dol_now();
		$comment->fk_element = $object->id;
		$comment->element_type = $object->element;
		$comment->fk_user_author = $user->id;
		$comment->entity = $conf->entity;
		if ($comment->create($user) > 0) {
			setEventMessages($langs->trans("CommentAdded"), null, 'mesgs');
			header('Location: '.$varpage.'?id='.$id.($withproject ? '&withproject=1' : ''));
			exit;
		} else {
			setEventMessages($comment->error, $comment->errors, 'errors');
			$action = '';
		}
	}
}
if ($action === 'updatecomment') {
	if ($commentWrite <= 0) {
		accessforbidden();
	}
	if ($comment->fetch($idcomment) >= 0) {
		// Verify the comment belongs to the current object to prevent IDOR
		if ($comment->fk_element != $object->id || $comment->element_type != $object->element) {
			accessforbidden();
		}
		$comment->description = GETPOST('comment_description', 'restricthtml');
		if ($comment->update($user) > 0) {
			setEventMessages($langs->trans("CommentAdded"), null, 'mesgs');
			header('Location: '.$varpage.'?id='.$id.($withproject ? '&withproject=1#comment' : ''));
			exit;
		} else {
			setEventMessages($comment->error, $comment->errors, 'errors');
			$action = '';
		}
	}
}
if ($action == 'deletecomment') {
	if ($commentDelete <= 0) {
		accessforbidden();
	}
	if ($comment->fetch($idcomment) >= 0) {
		// Verify the comment belongs to the current object to prevent IDOR
		if ($comment->fk_element != $object->id || $comment->element_type != $object->element) {
			accessforbidden();
		}
		if ($comment->delete($user) > 0) {
			setEventMessages($langs->trans("CommentDeleted"), null, 'mesgs');
			header('Location: '.$varpage.'?id='.$id.($withproject ? '&withproject=1' : ''));
			exit;
		} else {
			setEventMessages($comment->error, $comment->errors, 'errors');
			$action = '';
		}
	}
}
