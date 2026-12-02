export function isSuperAdmin(user) {
  return Boolean(user && user.global_role === 'super_admin');
}

export function canManageMembers(user) {
  if (!user) return false;
  return user.global_role === 'super_admin' || user.global_role === 'koordinator_divisi';
}

export function canManageDivision(user, divisionId) {
  if (!user) return false;
  if (isSuperAdmin(user)) return true;

  const hasGlobalDivisionRole =
    user.global_role === 'koordinator_divisi' || user.global_role === 'sekretaris_divisi';

  if (hasGlobalDivisionRole) {
    if (!divisionId || !user.division_id) return true;
    if (Number(user.division_id) === Number(divisionId)) return true;
  }

  const divisionMembers = Array.isArray(user.division_members)
    ? user.division_members
    : Array.isArray(user.divisions)
      ? user.divisions
      : [];

  return divisionMembers.some((entry) => {
    const entryDivId = entry.division_id ?? entry.id;
    const roleInDiv = entry.role_in_division ?? entry.pivot?.role_in_division;
    const matchesDiv = !divisionId || Number(entryDivId) === Number(divisionId);
    const hasManagerRole =
      roleInDiv === 'koordinator' ||
      roleInDiv === 'sekretaris' ||
      roleInDiv === 'koordinator_divisi' ||
      roleInDiv === 'sekretaris_divisi';
    return matchesDiv && hasManagerRole;
  });
}

export function canManageEvent(user, eventId) {
  if (!user) return false;
  if (isSuperAdmin(user)) return true;
  if (user.global_role === 'koordinator_acara') return true;

  const eventMembers = Array.isArray(user.event_members)
    ? user.event_members
    : Array.isArray(user.events)
      ? user.events
      : [];

  return eventMembers.some((entry) => {
    const entryEventId = entry.event_id ?? entry.id;
    const matchesEvent = !eventId || Number(entryEventId) === Number(eventId);
    if (!matchesEvent) return false;

    const roleInEvent = String(
      entry.role_in_event ?? entry.pivot?.role_in_event ?? '',
    ).toLowerCase();
    const sieName = String(entry.sie_name ?? entry.pivot?.sie_name ?? '').toLowerCase();

    return (
      roleInEvent.includes('koor') ||
      roleInEvent.includes('sekretaris') ||
      sieName.includes('koor') ||
      sieName.includes('sekretaris')
    );
  });
}

export function canApproveTask(user, task) {
  if (!user || !task) return false;
  if (isSuperAdmin(user)) return true;

  if (task.event_id && canManageEvent(user, task.event_id)) {
    return true;
  }

  if (task.division_id && canManageDivision(user, task.division_id)) {
    return true;
  }

  if (!task.event_id && !task.division_id) {
    return canManageDivision(user) || canManageEvent(user);
  }

  return false;
}

export function canManageTasks(user) {
  if (!user) return false;
  if (isSuperAdmin(user)) return true;

  if (
    user.global_role === 'koordinator_divisi' ||
    user.global_role === 'sekretaris_divisi' ||
    user.global_role === 'koordinator_acara'
  ) {
    return true;
  }

  return canManageDivision(user) || canManageEvent(user);
}

