import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { api, setUnauthorizedHandler, tokenStore } from './api';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(Boolean(tokenStore.get()));
  const [notice, setNotice] = useState('');

  const clear = useCallback((message = '') => {
    tokenStore.clear();
    setUser(null);
    setNotice(message);
  }, []);

  useEffect(() => {
    setUnauthorizedHandler(() => clear('Your session has ended. Please sign in again.'));
    if (!tokenStore.get()) return;
    api('/me')
      .then((data) => setUser(data.user))
      .catch((err) => {
        // A 401 is already handled above, with its "session has ended" message (NFR-18).
        if (err.status !== 401) clear();
      })
      .finally(() => setLoading(false));
  }, [clear]);

  const login = useCallback(async (email, password) => {
    const data = await api('/login', { method: 'POST', body: { email, password } });
    tokenStore.set(data.token);
    setNotice('');
    setUser(data.user);
  }, []);

  const logout = useCallback(async () => {
    try {
      await api('/logout', { method: 'POST' });
    } finally {
      clear('You have been signed out.');
    }
  }, [clear]);

  const value = useMemo(() => ({ user, loading, login, logout, notice }), [user, loading, login, logout, notice]);
  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  return useContext(AuthContext);
}

/** Mirrors backend/app/Support/Access.php so the UI only offers allowed actions. */
export function can(user, action, teamId) {
  if (!user) return false;
  const admin = user.role === 'admin';
  const coach = user.role === 'coach';
  const staffWith = (m) => user.role === 'staff' && user.modules.includes(m);
  const coachesTeam = coach && user.teams.some((t) => t.id === Number(teamId));

  switch (action) {
    case 'manageUsers':
    case 'manageClub':
      return admin;
    case 'updateAvailability':
      return admin || staffWith('players') || coachesTeam;
    case 'viewPlayers':
      return admin || coach || staffWith('players');
    case 'managePlayers':
      return admin || staffWith('players');
    case 'manageSports':
    case 'manageTeams':
      return admin;
    case 'editTeams':
      return admin || staffWith('teams');
    case 'viewMatches':
      return admin || coach || staffWith('matches');
    case 'scheduleMatch':
      return admin || staffWith('matches') || (teamId === undefined ? coach : coachesTeam);
    case 'recordResult':
      return staffWith('matches') || coachesTeam;
    case 'viewTraining':
      return admin || coach || staffWith('training');
    case 'scheduleTraining':
      return admin || staffWith('training') || (teamId === undefined ? coach : coachesTeam);
    case 'recordAttendance':
      return staffWith('training') || coachesTeam;
    case 'manageIndicators':
    case 'manageStaff':
      return admin;
    case 'recordStatistics':
      return staffWith('matches') || coachesTeam;
    case 'viewStatistics':
      return admin || staffWith('players') || staffWith('matches') || (teamId === undefined ? coach : coachesTeam);
    case 'viewReports':
      return admin || coach;
    case 'viewStaff':
      return admin || staffWith('staff') || staffWith('teams');
    default:
      return false;
  }
}
