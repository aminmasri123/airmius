import { randomUUID } from 'node:crypto';
import { airmiusPeople } from './airmius.mjs';
import { people } from './store.mjs';

export const initialTeam = [...people, ...airmiusPeople].map(person => ({
  ...person,
  roleId: person.id,
  builtin: true
}));

export const employeeRoles = initialTeam.filter(person => person.id !== 'ceo')
  .map(({ roleId, role, provider, department, color }) => ({ roleId, role, provider, department, color }));

export function attachTeam(store, workspace) {
  store.seedEmployees(workspace ? initialTeam : initialTeam.filter(person => people.some(base => base.id === person.id)));
  return {
    roles: employeeRoles,
    edit(person, name, roleId) {
      const profile = employeeRoles.find(role => role.roleId === roleId);
      if (!profile) return undefined;
      return store.saveEmployee({ ...person, ...profile, name });
    },
    add(name, roleId) {
      const profile = employeeRoles.find(role => role.roleId === roleId);
      if (!profile) return undefined;
      return store.saveEmployee({ ...profile, id: randomUUID(), name, builtin: false });
    },
    available(roleId) {
      return store.employees().filter(person => person.roleId === roleId);
    }
  };
}
