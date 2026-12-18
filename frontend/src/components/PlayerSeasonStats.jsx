import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api } from '../api';
import { formatDate } from './ui';
import SeasonPicker from './SeasonPicker';

/** FR-36: a player's season totals per indicator, and the match entries they are summed from. */
export default function PlayerSeasonStats({ playerId }) {
  const [season, setSeason] = useState('');
  const [data, setData] = useState(null);
  const [error, setError] = useState(null);

  useEffect(() => {
    api(`/players/${playerId}/statistics`, { query: { season } })
      .then((d) => {
        setData(d);
        setError(null);
      })
      .catch(setError);
  }, [playerId, season]);

  if (error) {
    // Users without statistics access simply don't see the section.
    return error.status === 403 ? null : <section className="card"><h2>Season statistics</h2><p className="error-text">{error.message}</p></section>;
  }
  if (!data) return <section className="card"><h2>Season statistics</h2><p className="muted">Loading…</p></section>;

  return (
    <section className="card" id="statistics">
      <div className="chart-head">
        <h2>Season statistics</h2>
        <SeasonPicker id="player-season" season={data.season} seasons={data.seasons} onChange={setSeason} />
      </div>
      {data.matches.length === 0 ? (
        <p className="muted">No statistics recorded for {data.season}.</p>
      ) : (
        <>
          <div className="total-tiles">
            <div className="stat"><span>Matches</span><strong>{data.appearances}</strong></div>
            {data.totals.map((t) => (
              <div className="stat" key={t.indicator_id}><span>{t.name}</span><strong>{t.total}</strong></div>
            ))}
          </div>
          <div className="table-wrap">
            <table>
              <caption className="sr-only">Statistics per match in {data.season}</caption>
              <thead>
                <tr>
                  <th scope="col">Match</th>
                  {data.indicators.map((i) => <th scope="col" key={i.id} className="num">{i.name}</th>)}
                </tr>
              </thead>
              <tbody>
                {data.matches.map((m) => (
                  <tr key={m.match_id}>
                    <th scope="row"><Link to={`/matches/${m.match_id}`}>vs {m.opponent_name}</Link> <small className="muted">{formatDate(m.match_date)}</small></th>
                    {data.indicators.map((i) => <td key={i.id} className="num">{m.values[i.id] ?? '—'}</td>)}
                  </tr>
                ))}
              </tbody>
              <tfoot>
                <tr>
                  <th scope="row">Season total</th>
                  {data.totals.map((t) => <td key={t.indicator_id} className="num"><strong>{t.total}</strong></td>)}
                </tr>
              </tfoot>
            </table>
          </div>
        </>
      )}
    </section>
  );
}
