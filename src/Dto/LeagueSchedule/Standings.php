<?php

declare(strict_types=1);

namespace HansPeterOrding\SleeperApiSymfonyBundle\Dto\LeagueSchedule;

use HansPeterOrding\SleeperApiSymfonyBundle\Entity\SleeperMatchup;

class Standings {
    /**
     * @var array<int, Rank>
     */
    public array $ranks = [];

    public function getRanks(): array
    {
        return $this->ranks;
    }

    public function setRanks(array $ranks): Standings
    {
        $this->ranks = $ranks;
        return $this;
    }

    public function addRank(Rank $rank): Standings
    {
        $this->ranks[] = $rank;
        return $this;
    }

    public function sortRanks(): Standings
    {
        usort($this->ranks, function (Rank $a, Rank $b) {
            if ($a->getGamesWon() !== $b->getGamesWon()) {
                return -1 * ($a->getGamesWon() <=> $b->getGamesWon());
            }

            if ($a->getGamesDraw() !== $b->getGamesDraw()) {
                return -1 * ($a->getGamesDraw() <=> $b->getGamesDraw());
            }

            if ($a->getPointsFor() !== $b->getPointsFor()) {
                return -1 * ($a->getPointsFor() <=> $b->getPointsFor());
            }

            return -1 * ($b->getPointsAgainst() <=> $a->getPointsAgainst());
        });

        foreach ($this->ranks as $key => $rank) {
            $rank->setRankNumber($key + 1);
            $this->ranks[$key] = $rank;
        }

        return $this;
    }

    public function getRankByRosterId(int $rosterId): ?Rank
    {
        foreach ($this->ranks as $rank) {
            if ($rank->getSleeperRoster()?->getRosterId() === $rosterId) {
                return $rank;
            }
        }
        return null;
    }

    /**
     * Legt die Raenge beider Seiten einer Paarung an, soweit vorhanden.
     *
     * Eine Paarung kann unvollstaendig sein: Der Spielplan wird aus den
     * gespeicherten Matchups gebaut, und fuer Ligen, die erst mitten in der
     * Saison starten (oder deren fruehe Wochen nie importiert wurden), gibt
     * es in Woche 1 keine Matchup-Zeilen. Frueher entstanden dann Raenge ohne
     * Roster, an denen getRankByRosterId() spaeter mit "getRosterId() on
     * null" abstuerzte. Seiten ohne Matchup oder Roster werden deshalb
     * uebersprungen; ihr Rang entsteht in applyMatchupResult() beim ersten
     * echten Matchup.
     */
    public function initMatchupRanks(Matchup $matchup): void
    {
        $this->getOrCreateRank($matchup->getSleeperMatchupHome());
        $this->getOrCreateRank($matchup->getSleeperMatchupAway());
    }

    private function getOrCreateRank(?SleeperMatchup $sleeperMatchup): ?Rank
    {
        if ($sleeperMatchup === null) {
            return null;
        }

        $roster = $sleeperMatchup->getRoster();
        $rosterId = $sleeperMatchup->getRosterId() ?? $roster?->getRosterId();
        if ($rosterId === null) {
            return null;
        }

        // Bestehender Rang zaehlt auch dann, wenn dieser Matchup-Zeile die
        // Roster-Relation fehlt (Zuordnung ueber die rosterId der Zeile).
        $rank = $this->getRankByRosterId($rosterId);
        if ($rank !== null) {
            return $rank;
        }

        if ($roster === null) {
            return null;
        }

        $rank = new Rank();
        $rank->setSleeperLeague($sleeperMatchup->getLeague());
        $rank->setSleeperRoster($roster);
        $rank->setSleeperUser($roster->getOwner());
        $this->addRank($rank);

        return $rank;
    }

    public function applyMatchupResult(Matchup $matchup, ScheduleWeek $scheduleWeek)
    {
        if (!$matchup->getSleeperMatchupHome() || !$matchup->getSleeperMatchupAway()) {
            return;
        }

        // Nicht ueber die Woche-1-Initialisierung voraussetzen: Teams, die
        // erst in einer spaeteren Woche auftauchen, bekommen hier ihren Rang.
        // Ohne Roster-Zuordnung laesst sich das Ergebnis keinem Rang
        // zuschreiben -> Paarung auslassen statt abstuerzen.
        $rankHome = $this->getOrCreateRank($matchup->getSleeperMatchupHome());
        $rankAway = $this->getOrCreateRank($matchup->getSleeperMatchupAway());
        if ($rankHome === null || $rankAway === null) {
            return;
        }

        if ($matchup->getSleeperMatchupHome()->getEffectivePoints() > $matchup->getSleeperMatchupAway()->getEffectivePoints()) {
            $rankHome->incGamesWon();
            $rankAway->incGamesLost();
        } elseif ($matchup->getSleeperMatchupAway()->getEffectivePoints() > $matchup->getSleeperMatchupHome()->getEffectivePoints()) {
            $rankHome->incGamesLost();
            $rankAway->incGamesWon();
        } else {
            if ($matchup->getSleeperMatchupHome()->getEffectivePoints() > 0 || $matchup->getSleeperMatchupAway()->getEffectivePoints() > 0) {
                $rankHome->incGamesDraw();
                $rankAway->incGamesDraw();
            }
        }

        if ($scheduleWeek->hasMedian) {
            if ($matchup->getSleeperMatchupHome()->getEffectivePoints() > $scheduleWeek->median) {
                $rankHome->incGamesWon();
            } elseif ($matchup->getSleeperMatchupHome()->getEffectivePoints() < $scheduleWeek->median) {
                $rankHome->incGamesLost();
            } elseif ($matchup->getSleeperMatchupHome()->getEffectivePoints() > 0) {
                $rankHome->incGamesDraw();
            }

            if ($matchup->getSleeperMatchupAway()->getEffectivePoints() > $scheduleWeek->median) {
                $rankAway->incGamesWon();
            } elseif ($matchup->getSleeperMatchupAway()->getEffectivePoints() < $scheduleWeek->median) {
                $rankAway->incGamesLost();
            } elseif ($matchup->getSleeperMatchupAway()->getEffectivePoints() > 0) {
                $rankAway->incGamesDraw();
            }
        }

        $rankHome->incPointsFor($matchup->getSleeperMatchupHome()->getEffectivePoints());
        $rankHome->incPointsAgainst($matchup->getSleeperMatchupAway()->getEffectivePoints());
        $rankAway->incPointsFor($matchup->getSleeperMatchupAway()->getEffectivePoints());
        $rankAway->incPointsAgainst($matchup->getSleeperMatchupHome()->getEffectivePoints());
    }
}
