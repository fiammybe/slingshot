<?php
declare(strict_types=1);

namespace Slingshot\Worker;

use Slingshot\Tools\ToolError;

/**
 * Who a tool call acts as. By default: nobody (the developer looking at the site from
 * outside, with no permission checks applied). With as_user: an existing user, by uid or
 * login name. With as_groups: a visitor who is a member of exactly these groups.
 */
final class ActingUser
{
	/** @param list<int> $groups */
	private function __construct(
		public readonly string $mode,
		public readonly ?int $uid,
		public readonly ?string $login,
		public readonly array $groups,
	) {
	}

	/** @param list<int>|null $asGroups */
	public static function apply(?string $asUser, ?array $asGroups): self
	{
		if ($asUser !== null && $asUser !== '') {
			$handler = \icms::handler('icms_member');
			$user = ctype_digit($asUser) ? $handler->getUser((int) $asUser) : null;
			if (!is_object($user)) {
				$found = $handler->getUsers(new \icms_db_criteria_Item('login_name', $asUser));
				$user = $found[0] ?? null;
			}
			if (!is_object($user)) {
				throw new ToolError("Unknown user: {$asUser} (give a uid or a login name).");
			}
			Boot::setUser($user);
			return new self('user', (int) $user->getVar('uid'), (string) $user->getVar('login_name'), array_map('intval', $user->getGroups()));
		}
		if ($asGroups !== null && $asGroups !== []) {
			$groups = array_values(array_unique(array_map('intval', $asGroups)));
			$anonymous = defined('ICMS_GROUP_ANONYMOUS') ? (int) ICMS_GROUP_ANONYMOUS : 3;
			if ($groups === [$anonymous]) {
				Boot::setUser(null);
			} else {
				$user = \icms::handler('icms_member')->createUser();
				$user->setGroups($groups);
				Boot::setUser($user);
			}
			return new self('groups', null, null, $groups);
		}
		return new self('developer', null, null, []);
	}

	public function isDeveloper(): bool
	{
		return $this->mode === 'developer';
	}

	/** @return array<string, mixed> */
	public function describe(): array
	{
		return match ($this->mode) {
			'user' => ['mode' => 'user', 'uid' => $this->uid, 'login_name' => $this->login, 'groups' => $this->groups],
			'groups' => ['mode' => 'groups', 'groups' => $this->groups],
			default => ['mode' => 'developer', 'note' => 'No user: data is shown without permission checks. Pass as_user or as_groups to see the site as a user.'],
		};
	}

	public function can(string $permission, int $itemId, int $moduleId = 1): ?bool
	{
		if ($this->isDeveloper()) {
			return null;
		}
		return (bool) \icms::handler('icms_member_groupperm')->checkRight($permission, $itemId, $this->groups, $moduleId);
	}
}
