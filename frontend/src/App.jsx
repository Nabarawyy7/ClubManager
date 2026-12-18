import { Navigate, Route, Routes, useLocation } from 'react-router-dom';
import { useAuth } from './auth';
import Layout from './components/Layout';
import LoginPage from './pages/LoginPage';
import DashboardPage from './pages/DashboardPage';
import PlayersPage from './pages/PlayersPage';
import PlayerFormPage from './pages/PlayerFormPage';
import PlayerProfilePage from './pages/PlayerProfilePage';
import TeamsPage from './pages/TeamsPage';
import SportsPage from './pages/SportsPage';
import MatchesPage from './pages/MatchesPage';
import MatchDetailPage from './pages/MatchDetailPage';
import TrainingPage from './pages/TrainingPage';
import TrainingDetailPage from './pages/TrainingDetailPage';
import AvailabilityPage from './pages/AvailabilityPage';
import UsersPage from './pages/UsersPage';
import ClubPage from './pages/ClubPage';
import IndicatorsPage from './pages/IndicatorsPage';
import MatchStatisticsPage from './pages/MatchStatisticsPage';
import TeamStatisticsPage from './pages/TeamStatisticsPage';
import ReportsPage from './pages/ReportsPage';
import StaffPage from './pages/StaffPage';

function RequireAuth({ children }) {
  const { user, loading } = useAuth();
  const location = useLocation();
  if (loading) return <p className="center muted">Loading…</p>;
  if (!user) return <Navigate to="/login" replace state={{ from: location.pathname }} />;
  return children;
}

export default function App() {
  return (
    <Routes>
      <Route path="/login" element={<LoginPage />} />
      <Route
        element={
          <RequireAuth>
            <Layout />
          </RequireAuth>
        }
      >
        <Route index element={<DashboardPage />} />
        <Route path="players" element={<PlayersPage />} />
        <Route path="players/new" element={<PlayerFormPage />} />
        <Route path="players/:id" element={<PlayerProfilePage />} />
        <Route path="players/:id/edit" element={<PlayerFormPage />} />
        <Route path="teams" element={<TeamsPage />} />
        <Route path="sports" element={<SportsPage />} />
        <Route path="matches" element={<MatchesPage />} />
        <Route path="matches/:id" element={<MatchDetailPage />} />
        <Route path="matches/:id/statistics" element={<MatchStatisticsPage />} />
        <Route path="teams/:id/statistics" element={<TeamStatisticsPage />} />
        <Route path="indicators" element={<IndicatorsPage />} />
        <Route path="reports" element={<ReportsPage />} />
        <Route path="staff" element={<StaffPage />} />
        <Route path="training" element={<TrainingPage />} />
        <Route path="training/:id" element={<TrainingDetailPage />} />
        <Route path="availability" element={<AvailabilityPage />} />
        <Route path="users" element={<UsersPage />} />
        <Route path="club" element={<ClubPage />} />
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}
