export type InspectionBox = {
    row: number;
    code: string;
    date: string;
    farm: string;
    grower: string | null;
    weight: string;
    occurrences: number;
    selection?: string;
    hands: {
        number: number;
        weight: string | null;
        fingers: number;
        defects: { code: string; count: number }[];
    }[];
};

export default function InspectionBoxList({
    boxes,
}: {
    boxes: InspectionBox[];
}) {
    return (
        <div className="divide-y">
            {boxes.map((box) => (
                <details key={box.code} className="py-2">
                    <summary>
                        {box.code} · {box.farm} · {box.grower} · {box.date} ·{' '}
                        {box.occurrences} defects
                    </summary>
                    <p>
                        Row {box.row} · Box weight {box.weight} kg
                    </p>
                    {box.selection && <p>{box.selection}</p>}
                    <ul>
                        {box.hands.map((hand) => (
                            <li key={hand.number}>
                                Hand {hand.number} · {hand.fingers} fingers ·{' '}
                                {hand.weight
                                    ? hand.weight + ' kg'
                                    : 'Weight unrecorded'}{' '}
                                ·{' '}
                                {hand.defects
                                    .map((d) => d.code + ' × ' + d.count)
                                    .join(', ') || 'No defects'}
                            </li>
                        ))}
                    </ul>
                </details>
            ))}
        </div>
    );
}
