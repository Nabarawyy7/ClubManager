import { useEffect, useState } from 'react';
import { NavLink, Outlet } from 'react-router-dom';
import { api } from '../api';
import { can, useAuth } from '../auth';

const ROLE_LABEL = { admin: 'Club Administrator', coach: 'Coach', staff: 'Club Staff' };

export default function Layout() {
  const { user, logout } = useAuth();
  const [clubName, setClubName] = useState('');

  // FR-07: show the club's name in the header; refresh it when the Admin edits it.
  useEffect(() => {
    const load = () => api('/club').then((d) => setClubName(d.data.name)).catch(() => {});
    load();
    window.addEventListener('club-updated', load);
    return () => window.removeEventListener('club-updated', load);
  }, []);

  const links = [
    { to: '/', label: 'Dashboard', show: true, end: true },
    { to: '/players', label: 'Players', show: can(user, 'viewPlayers') },
    { to: '/teams', label: 'Teams', show: true },
    { to: '/sports', label: 'Sports', show: true },
    { to: '/matches', label: 'Matches', show: can(user, 'viewMatches') },
    { to: '/training', label: 'Training', show: can(user, 'viewTraining') },
    { to: '/availability', label: 'Availability', show: can(user, 'viewPlayers') },
    { to: '/club', label: 'Club', show: true },
    { to: '/users', label: 'Users', show: can(user, 'manageUsers') },
  ];

  return (
    <div className="shell">
      <header className="topbar">
        <div className="brand">
          ClubManager{clubName && <small> · {clubName}</small>}
        </div>
        <nav aria-label="Main">
          {links
            .filter((l) => l.show)
            .map((l) => (
              <NavLink key={l.to} to={l.to} end={l.end}>
                {l.label}
              </NavLink>
            ))}
        </nav>
        <div className="who">
          <span>
            {user.name} <small>· {ROLE_LABEL[user.role]}</small>
          </span>
          <button type="button" className="btn ghost" onClick={logout}>
            Sign out
          </button>
        </div>
      </header>
      <main className="content">
        <Outlet />
      </main>
    </div>
  );
}
