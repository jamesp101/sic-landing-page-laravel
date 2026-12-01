import { describe, expect, it } from 'vitest';
import { normaliseOrgPeople, orgPeopleTree, type OrgPersonNode } from '../blocks/block-types/org-chart';
import type { OrgPerson } from '../blocks/types';
import { fixture, label } from './fixtures';

interface PeopleCase {
    name: string;
    people: OrgPerson[];
    normalised: OrgPerson[];
    tree: OrgPersonNode[];
}

// Mirrors tests/Unit/Content/OrgPeopleParityTest.php.
describe('org-people.json', () => {
    const cases = fixture<PeopleCase[]>('Content', 'org-people');
    it.each(cases.map((c, i) => [label(c, i), c] as const))('%s', (_name, c) => {
        const normalised = normaliseOrgPeople(c.people);
        expect(normalised).toEqual(c.normalised);
        expect(orgPeopleTree(normalised)).toEqual(c.tree);
    });

    it('does not change the list it is given', () => {
        const people: OrgPerson[] = [{ id: 'a', name: 'Ana', role: '', imageUrl: '', parentId: 'a' }];
        normaliseOrgPeople(people);
        expect(people[0].parentId).toBe('a');
    });
});
