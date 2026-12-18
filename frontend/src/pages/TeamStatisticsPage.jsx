import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { api } from '../api';
import { Notice, teamLabel } from '../components/ui';
import SeasonPicker from '../components/SeasonPicker';

/** FR-36: a team's season totals per player and per indicator. The team total is the sum of all entries (NFR-23). */
export default function TeamStatisticsPage() {
  const { id } = useParams();
  const [season, setSeason] = useState('');
  const [data, setData] = useState(null);
  const [error, setError] = useState(null);

  useEffect(() => {
    api(`/teams/${id}/statistics`, { query: { season } })
      .then((d) => {
        setData(d);
        setError(null);
      })
      .catch(setError);
  }, [id, season]);

  if (error) {
    return (
      <>
        <p><Link to="/teams">← Teams</Link></p>
        <Notice kind="error">{error.status === 403 ? 'You do not have access to this team\'s statistics.' : error.message}</Notice>
      </>
    );
  }
  if (!data) return <p className="muted">Loading statistics…</p>;

  const { indicators, players } = data;

  return (
    <>
      <p><Link to="/teams">← Teams</Link></p>
      <div className="page-head">
        <h1>{teamLabel(data.team)}: season statistics</h1>
        <SeasonPicker season={data.season} seasons={data.seasons} onChange={setSeason} />
      </div>

      {players.length === 0 ? (
        <p className="empty">No statistics have been recorded for this team in {data.season}.</p>
      ) : (
        <>
          <div className="total-tiles">
            <div className="stat"><span>Matches with statistics</span><strong>{data.matches_with_statistics}</strong></div>
            {indicators.slice(0, 5).map((ind) => (
              <div className="stat" key={ind.id}><span>{ind.name}</span><strong>{data.team_totals[ind.id] ?? 0}</strong></div>
            ))}
          </div>
          <div className="table-wrap card">
            <table>
              <caption className="sr-only">Season totals per player</caption>
              <thead>
                <tr>
                  <th scope="col">Player</th>
                  <th scope="col" className="num">Matches</th>
                  {indicators.map((ind) => (
                    <th scope="col" key={ind.id} className="num">
                      {ind.name}{!ind.is_active && <small className="muted"> (deactivated)</small>}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {players.map((p) => (
                  <tr key={p.player_id}>
                    <th scope="row"><Link to={`/players/${p.player_id}`}>{p.full_name}</Link> <small className="muted">{p.player_code}</small></th>
                    <td className="num">{p.appearances}</td>
                    {indicators.map((ind) => <td key={ind.id} className="num">{p.totals[ind.id] ?? 0}</td>)}
                  </tr>
                ))}
              </tbody>
              <tfoot>
                <tr>
                  <th scope="row">Team total</th>
                  <td className="num">{data.matches_with_statistics}</td>
                  {indicators.map((ind) => <td key={ind.id} className="num"><strong>{data.team_totals[ind.id] ?? 0}</strong></td>)}
                </tr>
              </tfoot>
            </table>
          </div>
        </>
      )}
    </>
  );
}
